<?php

namespace App\Services;

use App\Models\Fact;
use App\Models\FactAudit;
use App\Models\MenuItem;
use App\Models\Source;
use Illuminate\Support\Facades\DB;

class FactExtractor
{
    public function __construct(private readonly GeminiClient $gemini) {}

    /**
     * Extract structured business facts (with supporting evidence) and menu/price rows from plain text.
     * Uses cached ai_response_json on the source when available.
     *
     * @return array<string, mixed>
     */
    public function extractFromText(string $rawText, Source $source, ?string $contextHint = null): array
    {
        if (is_array($source->ai_response_json) && isset($source->ai_response_json['facts'])) {
            $decoded = $source->ai_response_json;
        } else {
            $businessName = $source->project?->business_name ?? '';
            $city = $source->project?->city ?? '';

            $systemInstruction = implode("\n", [
                'You extract ONLY verified factual business details from the provided source text.',
                'Golden Rule: NEVER invent, guess, or extrapolate facts not explicitly written in the text.',
                'Allowed fact fields: business_name, tagline, about, phone, whatsapp, email, address, city, hours, service, website, instagram, facebook, testimonial.',
                'For EVERY fact, include "evidence": an exact verbatim quote or excerpt (up to 180 chars) from the source text supporting it.',
                'If the text includes a menu or price list, also populate menu_items with name, price (exact string as written or null), description, and confidence (0.0 to 1.0).',
                'Return strictly a JSON object with keys: "facts" (array of {field, value, evidence, confidence}) and "menu_items" (array of {name, price, description, confidence}).',
            ]);

            $prompt = sprintf(
                "Business context: %s%s\nSource type: %s (%s)\n%s\n\nSOURCE TEXT:\n%s",
                $businessName,
                $city !== '' ? " in {$city}" : '',
                $source->type,
                $source->label ?? 'source',
                $contextHint ? "Hint: {$contextHint}\n" : '',
                mb_substr($rawText, 0, 20000)
            );

            $decoded = $this->gemini->generateJson($prompt, $systemInstruction);
            $source->update(['ai_response_json' => $decoded]);
        }

        $this->persistExtraction($source, $decoded);

        return $decoded;
    }

    /**
     * Persist extracted facts and menu items for a source idempotently.
     *
     * @param  array<string, mixed>  $decoded
     */
    public function persistExtraction(Source $source, array $decoded): void
    {
        DB::transaction(function () use ($source, $decoded): void {
            Fact::query()
                ->where('source_id', $source->id)
                ->where('status', 'unverified')
                ->delete();

            MenuItem::query()
                ->where('source_id', $source->id)
                ->where('confirmed', false)
                ->delete();

            $facts = is_array($decoded['facts'] ?? null) ? $decoded['facts'] : [];
            $sourceTimestamp = $source->updated_at ?? now();

            foreach ($facts as $item) {
                if (! is_array($item)) {
                    continue;
                }

                $field = mb_substr(strtolower(trim((string) ($item['field'] ?? ''))), 0, 64);
                $value = trim((string) ($item['value'] ?? ''));
                if ($field === '' || $value === '') {
                    continue;
                }

                $evidence = isset($item['evidence']) ? trim((string) $item['evidence']) : '';
                if ($evidence === '' && ! empty($source->raw_text)) {
                    $evidence = mb_substr(trim($source->raw_text), 0, 180);
                }

                $confidence = isset($item['confidence']) && is_numeric($item['confidence'])
                    ? max(0.0, min(1.0, (float) $item['confidence']))
                    : 0.85;

                $fact = Fact::create([
                    'project_id' => $source->project_id,
                    'source_id' => $source->id,
                    'field' => $field,
                    'value' => $value,
                    'normalized_value' => ConflictDetector::normalize($field, $value),
                    'evidence' => $evidence !== '' ? $evidence : null,
                    'metadata_json' => [
                        'source_type' => $source->type,
                        'source_label' => $source->label,
                    ],
                    'source_updated_at' => $sourceTimestamp,
                    'confidence' => $confidence,
                    'status' => 'unverified',
                ]);

                FactAudit::create([
                    'fact_id' => $fact->id,
                    'action' => 'extracted',
                    'old_value' => null,
                    'new_value' => $fact->value,
                    'by' => 'system',
                ]);
            }

            $menuItems = is_array($decoded['menu_items'] ?? null) ? $decoded['menu_items'] : [];
            foreach ($menuItems as $menu) {
                if (! is_array($menu)) {
                    continue;
                }

                $name = trim((string) ($menu['name'] ?? ''));
                if ($name === '') {
                    continue;
                }

                $price = isset($menu['price']) ? trim((string) $menu['price']) : null;
                $description = isset($menu['description']) ? trim((string) $menu['description']) : null;
                $confidence = isset($menu['confidence']) && is_numeric($menu['confidence'])
                    ? max(0.0, min(1.0, (float) $menu['confidence']))
                    : 0.75;

                MenuItem::create([
                    'project_id' => $source->project_id,
                    'source_id' => $source->id,
                    'name' => mb_substr($name, 0, 255),
                    'price' => $price !== '' ? mb_substr((string) $price, 0, 64) : null,
                    'description' => $description !== '' ? $description : null,
                    'confidence' => $confidence,
                    'confirmed' => false,
                ]);
            }
        });
    }
}
