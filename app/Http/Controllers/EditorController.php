<?php

namespace App\Http\Controllers;

use App\Models\Fact;
use App\Models\FactAudit;
use App\Models\MenuItem;
use App\Models\Project;
use App\Models\Section;
use App\Models\Source;
use App\Services\ConflictDetector;
use App\Services\FactChecker;
use App\Services\SiteGenerator;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Throwable;

class EditorController extends Controller
{
    public function index(string $token, FactChecker $factChecker): View|RedirectResponse
    {
        $project = Project::query()
            ->where('token', $token)
            ->with(['site.sections', 'facts.source', 'menuItems.source', 'sources'])
            ->firstOrFail();

        if (! $project->site) {
            return redirect()
                ->route('projects.generating', $project->token)
                ->with('status', 'Generate a website draft first before opening the editor.');
        }

        $site = $project->site;
        $summary = $factChecker->summarizeSite($site);

        $usableFacts = $project->facts()
            ->usable()
            ->with('source')
            ->orderBy('field')
            ->orderBy('id')
            ->get()
            ->keyBy('id');

        $confirmedMenuItems = $project->menuItems()
            ->confirmed()
            ->with('source')
            ->orderBy('id')
            ->get()
            ->keyBy('id');

        return view('projects.editor', [
            'project' => $project,
            'site' => $site,
            'summary' => $summary,
            'usableFacts' => $usableFacts,
            'confirmedMenuItems' => $confirmedMenuItems,
            'initialSections' => $this->serializeSections($site, $usableFacts, $confirmedMenuItems),
            'initialAudits' => $this->serializeAudits($project, $site),
        ]);
    }

    public function recheck(string $token, FactChecker $factChecker): JsonResponse
    {
        $project = Project::query()->where('token', $token)->with('site')->firstOrFail();
        $site = $project->site;

        if (! $site) {
            return response()->json(['message' => 'No generated site found.'], 404);
        }

        $summary = $factChecker->checkSite($site);

        return response()->json($this->editorResponse($project, $site->fresh('sections'), $summary));
    }

    public function preview(Request $request, string $token): View
    {
        $project = Project::query()
            ->where('token', $token)
            ->with(['site.sections', 'facts.source', 'menuItems.source', 'sources'])
            ->firstOrFail();

        $site = $project->site;
        if (! $site) {
            abort(404);
        }

        $trustMode = $request->boolean('trust');
        $requestedTheme = $request->query('theme');
        $validThemes = array_keys(config('themes.presets', []));
        $previewTheme = is_string($requestedTheme) && in_array($requestedTheme, $validThemes, true)
            ? $requestedTheme
            : null;
        $previewDark = $request->has('dark') ? $request->boolean('dark') : null;
        $usableFacts = $project->facts()
            ->usable()
            ->with('source')
            ->get()
            ->keyBy('id');

        $imagesById = $project->sources
            ->where('type', 'image')
            ->where('status', 'ok')
            ->keyBy('id');

        return view('sites.show', [
            'project' => $project,
            'site' => $site,
            'themeKey' => $previewTheme ?? $site->theme,
            'previewDark' => $previewDark,
            'sections' => $site->sections->where('visible', true)->values(),
            'usableFacts' => $usableFacts,
            'imagesById' => $imagesById,
            'trustMode' => $trustMode,
            'isPreview' => true,
        ]);
    }

    public function updateTheme(Request $request, string $token): JsonResponse
    {
        $project = Project::query()->where('token', $token)->with('site')->firstOrFail();
        $site = $project->site;

        if (! $site) {
            return response()->json(['message' => 'No generated site found.'], 404);
        }

        $data = $request->validate([
            'theme' => ['sometimes', 'required', 'string', Rule::in(array_keys(config('themes.presets', [])))],
            'dark_mode' => ['sometimes', 'boolean'],
        ]);

        if ($data === []) {
            return response()->json(['message' => 'Provide a theme or dark_mode preference.'], 422);
        }

        $updates = [];
        if (array_key_exists('theme', $data)) {
            $updates['theme'] = $data['theme'];
        }
        if (array_key_exists('dark_mode', $data)) {
            $updates['dark_mode'] = (bool) $data['dark_mode'];
        }

        $site->update($updates);

        return response()->json([
            'theme' => $site->theme,
            'dark_mode' => (bool) $site->dark_mode,
        ]);
    }

    public function updateSection(
        Request $request,
        string $token,
        Section $section,
        FactChecker $factChecker
    ): JsonResponse {
        [$project, $site] = $this->resolveSection($token, $section);

        $data = $request->validate([
            'content' => ['required', 'array'],
        ]);

        $incoming = $data['content'];
        $existing = is_array($section->content_json) ? $section->content_json : [];

        // Preserve structural keys while updating editable copy fields and sentences.
        $merged = array_merge($existing, $this->sanitizeEditableFields($section->type, $incoming, $existing));

        if (isset($incoming['sentences']) && is_array($incoming['sentences'])) {
            $merged['sentences'] = collect($incoming['sentences'])
                ->filter(fn ($s) => is_array($s) && trim((string) ($s['text'] ?? '')) !== '')
                ->map(fn ($s) => [
                    'text' => trim((string) $s['text']),
                    'fact_ids' => array_values(array_map('intval', is_array($s['fact_ids'] ?? null) ? $s['fact_ids'] : [])),
                    'menu_item_ids' => array_values(array_map('intval', is_array($s['menu_item_ids'] ?? null) ? $s['menu_item_ids'] : [])),
                ])
                ->values()
                ->all();
        }

        // Re-check any edited text fields by mirroring headline/tagline/subfields against FactChecker if changed,
        // and check all sentences deterministically.
        $section->update(['content_json' => $merged]);
        $summary = $factChecker->checkSite($site);

        return response()->json($this->editorResponse($project, $site->fresh('sections'), $summary));
    }

    public function toggleVisibility(
        Request $request,
        string $token,
        Section $section
    ): JsonResponse {
        [$project, $site] = $this->resolveSection($token, $section);

        $data = $request->validate([
            'visible' => ['required', 'boolean'],
        ]);

        $section->update(['visible' => (bool) $data['visible']]);
        $summary = app(FactChecker::class)->summarizeSite($site);

        return response()->json($this->editorResponse($project, $site->fresh('sections'), $summary));
    }

    public function regenerateSection(
        Request $request,
        string $token,
        Section $section,
        SiteGenerator $generator,
        FactChecker $factChecker
    ): JsonResponse {
        [$project, $site] = $this->resolveSection($token, $section);

        $data = $request->validate([
            'instruction' => ['nullable', 'string', 'max:500'],
        ]);

        try {
            $generator->regenerateSection($section, $data['instruction'] ?? null);
        } catch (Throwable $e) {
            return response()->json([
                'message' => $e->getMessage(),
            ], 422);
        }

        $freshSite = $site->fresh('sections');
        $summary = $factChecker->summarizeSite($freshSite);

        return response()->json($this->editorResponse($project, $freshSite, $summary));
    }

    public function confirmUnsupportedSentence(
        string $token,
        Section $section,
        int $index,
        FactChecker $factChecker
    ): JsonResponse {
        [$project, $site] = $this->resolveSection($token, $section);

        $content = is_array($section->content_json) ? $section->content_json : [];
        $sentences = is_array($content['sentences'] ?? null) ? $content['sentences'] : [];

        if (! isset($sentences[$index]) || ! is_array($sentences[$index])) {
            return response()->json(['message' => 'Sentence not found.'], 404);
        }

        $sentenceText = trim((string) ($sentences[$index]['text'] ?? ''));
        if ($sentenceText === '') {
            return response()->json(['message' => 'Sentence is empty.'], 422);
        }

        DB::transaction(function () use ($project, $section, &$sentences, $index, $sentenceText, $content): void {
            $fact = Fact::create([
                'project_id' => $project->id,
                'source_id' => null,
                'field' => $section->type === 'hours_location' ? 'hours' : ($section->type === 'pricing' ? 'service' : 'about'),
                'value' => $sentenceText,
                'normalized_value' => ConflictDetector::normalize('about', $sentenceText),
                'evidence' => 'Confirmed directly by owner in Visual Editor (Trust Receipts).',
                'metadata_json' => ['source_type' => 'user_provided', 'section_id' => $section->id],
                'source_updated_at' => now(),
                'confidence' => 1.0,
                'status' => 'user_provided',
            ]);

            FactAudit::create([
                'fact_id' => $fact->id,
                'action' => 'user_confirmed',
                'old_value' => null,
                'new_value' => $sentenceText,
                'by' => 'user',
            ]);

            $factIds = is_array($sentences[$index]['fact_ids'] ?? null) ? $sentences[$index]['fact_ids'] : [];
            $factIds[] = $fact->id;
            $sentences[$index]['fact_ids'] = array_values(array_unique(array_map('intval', $factIds)));
            $content['sentences'] = $sentences;
            $section->update(['content_json' => $content]);
        });

        $summary = $factChecker->checkSite($site->fresh('sections'));

        return response()->json($this->editorResponse($project, $site->fresh('sections'), $summary));
    }

    public function removeSentence(
        string $token,
        Section $section,
        int $index,
        FactChecker $factChecker
    ): JsonResponse {
        [$project, $site] = $this->resolveSection($token, $section);

        $content = is_array($section->content_json) ? $section->content_json : [];
        $sentences = is_array($content['sentences'] ?? null) ? $content['sentences'] : [];

        if (! isset($sentences[$index])) {
            return response()->json(['message' => 'Sentence not found.'], 404);
        }

        $removedText = trim((string) ($sentences[$index]['text'] ?? ''));

        array_splice($sentences, $index, 1);
        $content['sentences'] = array_values($sentences);
        $section->update(['content_json' => $content]);

        FactAudit::create([
            'fact_id' => null,
            'site_id' => $site->id,
            'section_id' => $section->id,
            'action' => 'claim_removed',
            'old_value' => $removedText,
            'new_value' => null,
            'by' => 'user',
        ]);

        $summary = $factChecker->checkSite($site->fresh('sections'));

        return response()->json($this->editorResponse($project, $site->fresh('sections'), $summary));
    }

    /**
     * @return array{0: Project, 1: \App\Models\Site}
     */
    private function resolveSection(string $token, Section $section): array
    {
        $project = Project::query()->where('token', $token)->with('site')->firstOrFail();
        $site = $project->site;

        if (! $site || $section->site_id !== $site->id) {
            abort(404);
        }

        return [$project, $site];
    }

    /**
     * @param  array<string, mixed>  $incoming
     * @param  array<string, mixed>  $existing
     * @return array<string, mixed>
     */
    private function sanitizeEditableFields(string $type, array $incoming, array $existing): array
    {
        $allowedByType = [
            'navbar' => ['brand_name', 'cta_label'],
            'hero' => ['headline', 'tagline', 'cta_label'],
            'about' => ['heading'],
            'services' => ['heading', 'items'],
            'pricing' => ['heading'],
            'gallery' => ['heading'],
            'hours_location' => ['heading', 'hours', 'address', 'city'],
            'contact' => ['heading', 'phone', 'whatsapp', 'email', 'website', 'instagram', 'facebook'],
            'testimonials' => ['heading'],
            'footer' => ['business_name'],
        ];

        $out = [];
        foreach (($allowedByType[$type] ?? ['heading']) as $key) {
            if (array_key_exists($key, $incoming)) {
                $val = $incoming[$key];
                $out[$key] = is_string($val) ? (trim($val) === '' ? null : trim($val)) : $val;
            }
        }

        return $out;
    }

    /**
     * @param  \Illuminate\Support\Collection<int, Fact>  $usableFacts
     * @param  \Illuminate\Support\Collection<int, MenuItem>  $confirmedMenuItems
     * @return array<int, array<string, mixed>>
     */
    private function serializeSections($site, $usableFacts, $confirmedMenuItems): array
    {
        return $site->sections->sortBy('position')->values()->map(function (Section $section) use ($usableFacts, $confirmedMenuItems): array {
            $content = is_array($section->content_json) ? $section->content_json : [];
            $sentences = is_array($content['sentences'] ?? null) ? $content['sentences'] : [];

            $citedFactIds = [];
            $citedMenuIds = [];
            foreach ($sentences as $sentence) {
                foreach (($sentence['fact_ids'] ?? []) as $fid) {
                    $citedFactIds[] = (int) $fid;
                }
                foreach (($sentence['menu_item_ids'] ?? []) as $mid) {
                    $citedMenuIds[] = (int) $mid;
                }
            }

            $factsUsed = collect(array_unique($citedFactIds))
                ->map(fn (int $id) => $usableFacts->get($id))
                ->filter()
                ->map(fn (Fact $f): array => [
                    'id' => $f->id,
                    'field' => $f->field,
                    'value' => $f->value,
                    'source' => $f->source?->label ?? ($f->status === 'user_provided' ? 'Owner input' : 'Source'),
                    'evidence' => $f->evidence,
                ])
                ->values()
                ->all();

            $menuUsed = collect(array_unique($citedMenuIds))
                ->map(fn (int $id) => $confirmedMenuItems->get($id))
                ->filter()
                ->map(fn (MenuItem $m): array => [
                    'id' => $m->id,
                    'name' => $m->name,
                    'price' => $m->price,
                    'source' => $m->source?->label ?? 'Menu',
                ])
                ->values()
                ->all();

            return [
                'id' => $section->id,
                'type' => $section->type,
                'label' => ucfirst(str_replace('_', ' & ', $section->type)),
                'position' => $section->position,
                'visible' => (bool) $section->visible,
                'content' => $content,
                'facts_used' => $factsUsed,
                'menu_used' => $menuUsed,
            ];
        })->all();
    }

    /**
     * @param  array<string, mixed>  $summary
     * @return array<string, mixed>
     */
    private function editorResponse(Project $project, $site, array $summary): array
    {
        $usableFacts = $project->facts()->usable()->with('source')->get()->keyBy('id');
        $confirmedMenuItems = $project->menuItems()->confirmed()->with('source')->get()->keyBy('id');

        return [
            'summary' => $summary,
            'sections' => $this->serializeSections($site, $usableFacts, $confirmedMenuItems),
            'audits' => $this->serializeAudits($project, $site),
        ];
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function serializeAudits(Project $project, $site): array
    {
        $factIds = $project->facts()->pluck('id');

        return FactAudit::query()
            ->where(function ($q) use ($factIds, $site): void {
                $q->whereIn('fact_id', $factIds)
                    ->orWhere('site_id', $site->id);
            })
            ->with(['fact', 'section'])
            ->orderByDesc('id')
            ->limit(25)
            ->get()
            ->map(fn (FactAudit $audit): array => [
                'id' => $audit->id,
                'action' => $audit->action,
                'field' => $audit->fact?->field ?? $audit->section?->type ?? 'site',
                'old_value' => $audit->old_value,
                'new_value' => $audit->new_value,
                'by' => $audit->by,
                'created_at' => $audit->created_at?->diffForHumans() ?? 'just now',
            ])
            ->values()
            ->all();
    }
}
