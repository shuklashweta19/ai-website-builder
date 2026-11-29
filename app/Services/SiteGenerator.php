<?php

namespace App\Services;

use App\Models\Fact;
use App\Models\MenuItem;
use App\Models\Project;
use App\Models\Section;
use App\Models\Site;
use App\Models\Source;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

class SiteGenerator
{
    public const SECTION_ORDER = [
        'navbar',
        'hero',
        'about',
        'services',
        'pricing',
        'gallery',
        'hours_location',
        'contact',
        'testimonials',
        'footer',
    ];

    public function __construct(
        private readonly GeminiClient $gemini,
        private readonly ConflictDetector $conflictDetector,
        private readonly FactChecker $factChecker
    ) {}

    /**
     * Generate a complete website from confirmed/user-provided facts only,
     * retrying once on invalid JSON, then running deterministic FactChecker.
     */
    public function generate(Project $project): Site
    {
        $readiness = $this->conflictDetector->readiness($project);
        if (! $readiness['can_generate']) {
            throw new RuntimeException(implode(' ', $readiness['blockers']));
        }

        if (! $this->gemini->isConfigured()) {
            throw new RuntimeException('GEMINI_API_KEY is not configured. Add your key in .env to generate website copy.');
        }

        /** @var Collection<int, Fact> $facts */
        $facts = $project->facts()
            ->usable()
            ->with('source')
            ->orderBy('field')
            ->orderBy('id')
            ->get();

        /** @var Collection<int, MenuItem> $menuItems */
        $menuItems = $project->menuItems()
            ->confirmed()
            ->orderBy('id')
            ->get();

        /** @var Collection<int, Source> $galleryImages */
        $galleryImages = $project->sources()
            ->where('type', 'image')
            ->where('status', 'ok')
            ->whereNotNull('path')
            ->orderBy('id')
            ->get();

        $allowedSections = $this->determineAllowedSections($project, $facts, $menuItems, $galleryImages);
        $promptPayload = $this->buildPrompt($project, $facts, $menuItems, $galleryImages, $allowedSections);

        $decoded = $this->callGeminiWithSingleRetry($promptPayload['system'], $promptPayload['prompt']);

        $site = DB::transaction(function () use ($project, $decoded, $facts, $menuItems, $galleryImages, $allowedSections): Site {
            $site = $project->site()->first();
            $suggestedTheme = app(BusinessCategoryDetector::class)->suggestPreset($project);
            if (! $site) {
                $site = Site::create([
                    'project_id' => $project->id,
                    'slug' => $this->uniqueSlug($project->business_name, $project->id),
                    'theme' => $suggestedTheme,
                    'published_at' => null,
                    'trust_score' => null,
                ]);
            } else {
                $site->sections()->delete();
            }

            $aiSections = collect($decoded['sections'] ?? [])->keyBy('type');

            $position = 1;
            foreach (self::SECTION_ORDER as $type) {
                if (! in_array($type, $allowedSections, true)) {
                    continue;
                }

                $rawSection = is_array($aiSections->get($type)) ? $aiSections->get($type) : [];
                $normalized = $this->normalizeSectionContent(
                    $type,
                    $rawSection,
                    $project,
                    $facts,
                    $menuItems,
                    $galleryImages,
                    $allowedSections
                );

                Section::create([
                    'site_id' => $site->id,
                    'type' => $type,
                    'position' => $position++,
                    'visible' => true,
                    'content_json' => $normalized,
                ]);
            }

            return $site->fresh(['sections', 'project']);
        });

        $this->factChecker->checkSite($site);

        return $site->fresh(['sections', 'project']);
    }

    /**
     * Regenerate a single section from confirmed facts with an optional user instruction.
     */
    public function regenerateSection(Section $section, ?string $instruction = null): Section
    {
        $site = $section->site()->with(['project', 'sections'])->firstOrFail();
        $project = $site->project;

        if (! $this->gemini->isConfigured()) {
            throw new RuntimeException('GEMINI_API_KEY is not configured. Add your key in .env to regenerate sections.');
        }

        /** @var Collection<int, Fact> $facts */
        $facts = $project->facts()
            ->usable()
            ->with('source')
            ->orderBy('field')
            ->orderBy('id')
            ->get();

        /** @var Collection<int, MenuItem> $menuItems */
        $menuItems = $project->menuItems()
            ->confirmed()
            ->orderBy('id')
            ->get();

        /** @var Collection<int, Source> $galleryImages */
        $galleryImages = $project->sources()
            ->where('type', 'image')
            ->where('status', 'ok')
            ->whereNotNull('path')
            ->orderBy('id')
            ->get();

        $allowedSections = $this->determineAllowedSections($project, $facts, $menuItems, $galleryImages);
        $factPayload = $facts->map(fn (Fact $f): array => [
            'id' => $f->id,
            'field' => $f->field,
            'value' => $f->value,
            'role' => $f->metadata_json['role'] ?? null,
            'source' => $f->source?->label ?? 'owner',
        ])->values()->all();

        $menuPayload = $menuItems->map(fn (MenuItem $m): array => [
            'id' => $m->id,
            'name' => $m->name,
            'price' => $m->price,
            'description' => $m->description,
        ])->values()->all();

        $system = implode("\n", [
            'You are regenerating ONE section of a business website under a strict Golden Rule: NEVER invent facts.',
            'Use ONLY the confirmed facts and confirmed menu items provided.',
            'Never invent prices, phone numbers, addresses, hours, years, or testimonials.',
            'Include a "sentences" array of { "text": string, "fact_ids": int[], "menu_item_ids": int[] } citing exact IDs.',
            'Return strictly a JSON object representing this single section.',
        ]);

        $inputJson = json_encode([
            'business_name' => $project->business_name,
            'city' => $project->city,
            'section_type' => $section->type,
            'current_content' => $section->content_json,
            'user_instruction' => $instruction ? trim($instruction) : null,
            'confirmed_facts' => $factPayload,
            'confirmed_menu_items' => $menuPayload,
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);

        $prompt = "Regenerate ONLY the \"{$section->type}\" section using the confirmed data below:\n\n{$inputJson}";

        $decoded = null;
        $lastError = null;
        for ($attempt = 1; $attempt <= 2; $attempt++) {
            try {
                $decoded = $this->gemini->generateJson($prompt, $system, null, 0.25);
                if (! is_array($decoded)) {
                    throw new RuntimeException('Expected JSON object for regenerated section.');
                }
                break;
            } catch (Throwable $e) {
                $lastError = $e;
                $decoded = null;
            }
        }

        if (! is_array($decoded)) {
            throw new RuntimeException('Could not regenerate this section: '.($lastError?->getMessage() ?? 'Invalid response'));
        }

        // Unwrap if Gemini nested under "section" or "sections[0]"
        if (isset($decoded['section']) && is_array($decoded['section'])) {
            $decoded = $decoded['section'];
        } elseif (isset($decoded['sections'][0]) && is_array($decoded['sections'][0])) {
            $decoded = $decoded['sections'][0];
        }

        $normalized = $this->normalizeSectionContent(
            $section->type,
            $decoded,
            $project,
            $facts,
            $menuItems,
            $galleryImages,
            $allowedSections
        );

        $section->update(['content_json' => $normalized]);
        $this->factChecker->checkSite($site->fresh(['project', 'sections']));

        return $section->fresh();
    }

    /**
     * Determine strictly which sections have confirmed backing data.
     * Sections without confirmed data are never generated.
     *
     * @param  Collection<int, Fact>  $facts
     * @param  Collection<int, MenuItem>  $menuItems
     * @param  Collection<int, Source>  $galleryImages
     * @return array<int, string>
     */
    public function determineAllowedSections(
        Project $project,
        Collection $facts,
        Collection $menuItems,
        Collection $galleryImages
    ): array {
        $fields = $facts->pluck('field')->unique()->all();

        $allowed = ['navbar', 'hero'];

        if (array_intersect($fields, ['about', 'tagline']) !== []) {
            $allowed[] = 'about';
        }

        if (in_array('service', $fields, true) || $menuItems->isNotEmpty()) {
            $allowed[] = 'services';
        }

        if ($menuItems->contains(fn (MenuItem $m): bool => $m->hasRealPrice())) {
            $allowed[] = 'pricing';
        }

        if ($galleryImages->isNotEmpty()) {
            $allowed[] = 'gallery';
        }

        if (array_intersect($fields, ['hours', 'address']) !== []) {
            $allowed[] = 'hours_location';
        }

        if (array_intersect($fields, ['phone', 'whatsapp', 'email', 'website', 'instagram', 'facebook']) !== []) {
            $allowed[] = 'contact';
        }

        if (in_array('testimonial', $fields, true)) {
            $allowed[] = 'testimonials';
        }

        $allowed[] = 'footer';

        return $allowed;
    }

    /**
     * Call Gemini JSON mode once, and retry exactly once if invalid JSON or invalid schema is returned.
     *
     * @return array<string, mixed>
     */
    private function callGeminiWithSingleRetry(string $systemInstruction, string $prompt): array
    {
        $lastException = null;

        for ($attempt = 1; $attempt <= 2; $attempt++) {
            try {
                $retryHint = $attempt === 2
                    ? "\n\nIMPORTANT RETRY NOTE: Your previous output was invalid JSON or missed the required \"sections\" schema. Return valid JSON ONLY matching the exact schema."
                    : '';

                $decoded = $this->gemini->generateJson($prompt.$retryHint, $systemInstruction, null, 0.1);
                $this->validateAiResponse($decoded);

                return $decoded;
            } catch (Throwable $e) {
                $lastException = $e;
            }
        }

        throw new RuntimeException(
            'We could not generate a valid website draft right now ('.$lastException?->getMessage().'). Your confirmed facts are safe — please try again.'
        );
    }

    /**
     * @param  array<mixed>  $decoded
     */
    public function validateAiResponse(array $decoded): void
    {
        if (! isset($decoded['sections']) || ! is_array($decoded['sections']) || $decoded['sections'] === []) {
            throw new RuntimeException('Missing or empty "sections" array in AI response.');
        }

        foreach ($decoded['sections'] as $idx => $section) {
            if (! is_array($section) || empty($section['type']) || ! is_string($section['type'])) {
                throw new RuntimeException("Section at index {$idx} is missing a valid string \"type\".");
            }

            if (isset($section['sentences'])) {
                if (! is_array($section['sentences'])) {
                    throw new RuntimeException("Section \"{$section['type']}\" has non-array \"sentences\".");
                }
                foreach ($section['sentences'] as $sentence) {
                    if (! is_array($sentence) || ! isset($sentence['text']) || ! is_string($sentence['text'])) {
                        throw new RuntimeException("Section \"{$section['type']}\" contains an invalid sentence entry.");
                    }
                    if (isset($sentence['fact_ids']) && ! is_array($sentence['fact_ids'])) {
                        throw new RuntimeException("Section \"{$section['type']}\" sentence \"fact_ids\" must be an array.");
                    }
                }
            }
        }
    }

    /**
     * @param  Collection<int, Fact>  $facts
     * @param  Collection<int, MenuItem>  $menuItems
     * @param  Collection<int, Source>  $galleryImages
     * @param  array<int, string>  $allowedSections
     * @return array{system: string, prompt: string}
     */
    private function buildPrompt(
        Project $project,
        Collection $facts,
        Collection $menuItems,
        Collection $galleryImages,
        array $allowedSections
    ): array {
        $system = implode("\n", [
            'You are building website copy for a real small business under a strict Golden Rule: NEVER invent facts.',
            'Rules:',
            '1. Use ONLY the confirmed facts and confirmed menu items provided in the input JSON.',
            '2. Return null for any field that has no confirmed fact.',
            '3. NEVER invent prices, phone numbers, addresses, hours, years in business, awards, ratings, or testimonials.',
            '4. Short, calm marketing phrasing is allowed ONLY if it introduces zero new factual claims.',
            '5. Include ONLY sections listed in "allowed_sections". Do NOT output disallowed sections.',
            '6. Every section MUST include a "sentences" array: [{ "text": string, "fact_ids": int[], "menu_item_ids": int[] }].',
            '   Every factual sentence MUST cite the exact fact_ids (and/or menu_item_ids) it used.',
            '7. Return strictly a JSON object with key "sections": an array of section objects.',
        ]);

        $factPayload = $facts->map(fn (Fact $f): array => [
            'id' => $f->id,
            'field' => $f->field,
            'value' => $f->value,
            'role' => $f->metadata_json['role'] ?? null,
            'source' => $f->source?->label ?? 'owner',
        ])->values()->all();

        $menuPayload = $menuItems->map(fn (MenuItem $m): array => [
            'id' => $m->id,
            'name' => $m->name,
            'price' => $m->price,
            'description' => $m->description,
        ])->values()->all();

        $imagePayload = $galleryImages->map(fn (Source $s): array => [
            'source_id' => $s->id,
            'label' => $s->label,
        ])->values()->all();

        $inputJson = json_encode([
            'business_name' => $project->business_name,
            'city' => $project->city,
            'allowed_sections' => $allowedSections,
            'confirmed_facts' => $factPayload,
            'confirmed_menu_items' => $menuPayload,
            'uploaded_images' => $imagePayload,
            'section_schemas' => [
                'navbar' => ['brand_name' => 'string', 'links' => '[{label, anchor}]', 'cta_label' => 'string|null', 'cta_href' => 'string|null', 'sentences' => '[]'],
                'hero' => ['headline' => 'string', 'tagline' => 'string|null', 'cta_label' => 'string|null', 'cta_href' => 'string|null', 'layout' => 'photo|gradient', 'sentences' => '[{text, fact_ids}]'],
                'about' => ['heading' => 'string', 'sentences' => '[{text, fact_ids}]'],
                'services' => ['heading' => 'string', 'items' => '[{name, description, price, fact_ids, menu_item_ids}]', 'sentences' => '[{text, fact_ids, menu_item_ids}]'],
                'pricing' => ['heading' => 'string', 'items' => '[{name, price, description, menu_item_id}]', 'sentences' => '[{text, fact_ids, menu_item_ids}]'],
                'gallery' => ['heading' => 'string', 'source_ids' => 'int[]', 'sentences' => '[]'],
                'hours_location' => ['heading' => 'string', 'hours' => 'string|null', 'address' => 'string|null', 'city' => 'string|null', 'sentences' => '[{text, fact_ids}]'],
                'contact' => ['heading' => 'string', 'phone' => 'string|null', 'whatsapp' => 'string|null', 'email' => 'string|null', 'website' => 'string|null', 'instagram' => 'string|null', 'facebook' => 'string|null', 'sentences' => '[{text, fact_ids}]'],
                'testimonials' => ['heading' => 'string', 'items' => '[{quote, fact_id}]', 'sentences' => '[{text, fact_ids}]'],
                'footer' => ['business_name' => 'string', 'note' => 'string|null', 'sentences' => '[]'],
            ],
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);

        $prompt = "Generate the Fresh Minimal website JSON for this business using ONLY the confirmed data below:\n\n{$inputJson}";

        return [
            'system' => $system,
            'prompt' => $prompt,
        ];
    }

    /**
     * Normalize each section deterministically so missing fields stay null and real confirmed IDs/images are wired.
     *
     * @param  array<string, mixed>  $raw
     * @param  Collection<int, Fact>  $facts
     * @param  Collection<int, MenuItem>  $menuItems
     * @param  Collection<int, Source>  $galleryImages
     * @param  array<int, string>  $allowedSections
     * @return array<string, mixed>
     */
    private function normalizeSectionContent(
        string $type,
        array $raw,
        Project $project,
        Collection $facts,
        Collection $menuItems,
        Collection $galleryImages,
        array $allowedSections
    ): array {
        $sentences = $this->sanitizeSentences($raw['sentences'] ?? []);

        $firstFactValue = function (string $field) use ($facts): ?string {
            $match = $facts->firstWhere('field', $field);

            return $match?->value;
        };

        $phone = $firstFactValue('phone');
        $whatsapp = $firstFactValue('whatsapp');

        return match ($type) {
            'navbar' => [
                'brand_name' => $firstFactValue('business_name') ?? $project->business_name,
                'links' => $this->buildNavLinks($allowedSections),
                'cta_label' => $phone ? 'Call now' : ($whatsapp ? 'WhatsApp' : null),
                'cta_href' => $phone ? 'tel:'.preg_replace('/\s+/', '', $phone) : null,
                'sentences' => $sentences,
            ],
            'hero' => [
                'headline' => (string) ($raw['headline'] ?? ($firstFactValue('business_name') ?? $project->business_name)),
                'tagline' => $raw['tagline'] ?? $firstFactValue('tagline'),
                'cta_label' => $phone ? 'Call us' : ($whatsapp ? 'Message on WhatsApp' : null),
                'cta_href' => $phone ? 'tel:'.preg_replace('/\s+/', '', $phone) : null,
                'layout' => $galleryImages->isNotEmpty() ? 'photo' : 'gradient',
                'hero_source_id' => $galleryImages->first()?->id,
                'sentences' => $sentences,
            ],
            'about' => [
                'heading' => (string) ($raw['heading'] ?? 'About us'),
                'sentences' => $sentences,
            ],
            'services' => [
                'heading' => (string) ($raw['heading'] ?? 'Services'),
                'items' => is_array($raw['items'] ?? null) ? array_values($raw['items']) : [],
                'sentences' => $sentences,
            ],
            'pricing' => [
                'heading' => (string) ($raw['heading'] ?? 'Menu & Pricing'),
                // Strictly bind pricing rows to confirmed MenuItems with a real price only.
                'items' => $menuItems->filter(fn (MenuItem $m): bool => $m->hasRealPrice())->map(fn (MenuItem $m): array => [
                    'menu_item_id' => $m->id,
                    'name' => $m->name,
                    'price' => $m->price,
                    'description' => $m->description,
                ])->values()->all(),
                'sentences' => $sentences,
            ],
            'gallery' => [
                'heading' => (string) ($raw['heading'] ?? 'Gallery'),
                'source_ids' => $galleryImages->pluck('id')->values()->all(),
                'sentences' => $sentences,
            ],
            'hours_location' => [
                'heading' => (string) ($raw['heading'] ?? 'Hours & Location'),
                'hours' => $firstFactValue('hours'),
                'address' => $firstFactValue('address'),
                'city' => $firstFactValue('city') ?? $project->city,
                'sentences' => $sentences,
            ],
            'contact' => [
                'heading' => (string) ($raw['heading'] ?? 'Contact'),
                'phone' => $phone,
                'whatsapp' => $whatsapp,
                'email' => $firstFactValue('email'),
                'website' => $firstFactValue('website'),
                'instagram' => $firstFactValue('instagram'),
                'facebook' => $firstFactValue('facebook'),
                'sentences' => $sentences,
            ],
            'testimonials' => [
                'heading' => (string) ($raw['heading'] ?? 'Customer words'),
                'items' => $facts->where('field', 'testimonial')->map(fn (Fact $f): array => [
                    'fact_id' => $f->id,
                    'quote' => $f->value,
                ])->values()->all(),
                'sentences' => $sentences,
            ],
            'footer' => [
                'business_name' => $firstFactValue('business_name') ?? $project->business_name,
                'last_updated' => now()->format('M j, Y'),
                'sentences' => $sentences,
            ],
            default => [
                'sentences' => $sentences,
            ],
        };
    }

    /**
     * @param  mixed  $rawSentences
     * @return array<int, array<string, mixed>>
     */
    private function sanitizeSentences(mixed $rawSentences): array
    {
        if (! is_array($rawSentences)) {
            return [];
        }

        $clean = [];
        foreach ($rawSentences as $item) {
            if (! is_array($item)) {
                continue;
            }
            $text = trim((string) ($item['text'] ?? ''));
            if ($text === '') {
                continue;
            }
            $clean[] = [
                'text' => $text,
                'fact_ids' => array_values(array_map('intval', is_array($item['fact_ids'] ?? null) ? $item['fact_ids'] : [])),
                'menu_item_ids' => array_values(array_map('intval', is_array($item['menu_item_ids'] ?? null) ? $item['menu_item_ids'] : [])),
            ];
        }

        return $clean;
    }

    /**
     * @param  array<int, string>  $allowedSections
     * @return array<int, array{label: string, anchor: string}>
     */
    private function buildNavLinks(array $allowedSections): array
    {
        $labels = [
            'about' => 'About',
            'services' => 'Services',
            'pricing' => 'Pricing',
            'gallery' => 'Gallery',
            'hours_location' => 'Hours & Location',
            'contact' => 'Contact',
        ];

        $links = [];
        foreach ($labels as $type => $label) {
            if (in_array($type, $allowedSections, true)) {
                $links[] = ['label' => $label, 'anchor' => "#{$type}"];
            }
        }

        return $links;
    }

    private function uniqueSlug(string $businessName, int $projectId): string
    {
        $base = Str::slug($businessName) ?: 'business';
        $slug = $base;
        $counter = 2;

        while (Site::query()->where('slug', $slug)->where('project_id', '!=', $projectId)->exists()) {
            $slug = "{$base}-{$counter}";
            $counter++;
        }

        return $slug;
    }
}
