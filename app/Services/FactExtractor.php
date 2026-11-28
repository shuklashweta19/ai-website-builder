<?php

namespace App\Services;

use App\Models\Fact;
use App\Models\FactAudit;
use App\Models\MenuItem;
use App\Models\Source;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use Throwable;

class FactExtractor
{
    public function __construct(private readonly GeminiClient $gemini) {}

    /**
     * Extract structured business facts (with supporting evidence) and menu/price rows from plain text.
     * Uses cached ai_response_json on the source when available.
     *
     * @return array<string, mixed>
     */
    public function extractFromText(
        string $rawText,
        Source $source,
        ?string $contextHint = null,
        ?CarbonInterface $realSourceDate = null
    ): array {
        if (is_array($source->ai_response_json) && isset($source->ai_response_json['facts'])) {
            $decoded = $source->ai_response_json;
        } else {
            $businessName = $source->project?->business_name ?? '';
            $city = $source->project?->city ?? '';

            $systemInstruction = implode("\n", [
                'You extract ONLY verified factual business details from the provided source text.',
                'Golden Rule: NEVER invent, guess, or extrapolate facts not explicitly written in the text.',
                'Allowed fact fields: business_name, tagline, about, phone, whatsapp, email, address, city, state, hours, service, website, instagram, facebook, testimonial.',
                'Important: Use "address" ONLY for street-level addresses (with road/street/building/pin). Use "city" or "state" for region-only names like "Pune" or "Maharashtra".',
                'For EVERY fact, include "evidence": an exact verbatim quote or excerpt (up to 180 chars) copied from the source text supporting it.',
                'Include "source_date": "YYYY-MM-DD" ONLY if an explicit publication/copyright/listing date is written in the text, otherwise null.',
                'If the text includes a menu or price list, also populate menu_items with name, price (exact string as written or null), description.',
                'Return strictly a JSON object with keys: "source_date", "facts" (array of {field, value, evidence, confidence}), and "menu_items" (array of {name, price, description}).',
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
            if ($realSourceDate !== null && empty($decoded['_source_date'])) {
                $decoded['_source_date'] = $realSourceDate->toIso8601String();
            }
            $source->update(['ai_response_json' => $decoded]);
        }

        $this->persistExtraction($source, $decoded, $realSourceDate);

        return $decoded;
    }

    /**
     * Persist extracted facts and menu items for a source idempotently.
     * Evidence is deterministically verified in plain PHP against source->raw_text.
     * Menu item confidence is deterministically computed in plain PHP (never trusting AI confidence).
     *
     * @param  array<string, mixed>  $decoded
     */
    public function persistExtraction(
        Source $source,
        array $decoded,
        ?CarbonInterface $realSourceDate = null
    ): void {
        $resolvedSourceDate = $this->resolveRealSourceDate($decoded, $realSourceDate);
        $projectCity = $source->project?->city;
        $rawText = $source->raw_text;

        DB::transaction(function () use ($source, $decoded, $resolvedSourceDate, $projectCity, $rawText): void {
            Fact::query()
                ->where('source_id', $source->id)
                ->where('status', 'unverified')
                ->delete();

            MenuItem::query()
                ->where('source_id', $source->id)
                ->where('confirmed', false)
                ->delete();

            $existingSpecificAddresses = Fact::query()
                ->where('project_id', $source->project_id)
                ->where('field', 'address')
                ->where('status', '!=', 'rejected')
                ->pluck('normalized_value')
                ->filter()
                ->all();

            $facts = is_array($decoded['facts'] ?? null) ? $decoded['facts'] : [];

            foreach ($facts as $item) {
                if (! is_array($item)) {
                    continue;
                }

                $field = mb_substr(strtolower(trim((string) ($item['field'] ?? ''))), 0, 64);
                $value = trim((string) ($item['value'] ?? ''));
                if ($field === '' || $value === '') {
                    continue;
                }

                // Region-only values must never be saved as address facts; reclassify to city or state.
                if ($field === 'address' && ConflictDetector::isBareRegionAddress($value, $projectCity)) {
                    $field = ConflictDetector::classifyRegionField($value, $projectCity);
                }

                $normalized = ConflictDetector::normalize($field, $value);

                // If a vaguer address is already contained in a more specific address on this project, skip it.
                if ($field === 'address' && mb_strlen($normalized) >= 3) {
                    $containedInExisting = false;
                    foreach ($existingSpecificAddresses as $existingNorm) {
                        if ($existingNorm !== $normalized && str_contains((string) $existingNorm, $normalized)) {
                            $containedInExisting = true;
                            break;
                        }
                    }
                    if ($containedInExisting) {
                        continue;
                    }
                    $existingSpecificAddresses[] = $normalized;
                }

                $evidence = isset($item['evidence']) ? trim((string) $item['evidence']) : '';
                $evidenceVerified = $this->evidenceFoundInSource($evidence, $rawText);

                $confidence = isset($item['confidence']) && is_numeric($item['confidence'])
                    ? max(0.0, min(1.0, (float) $item['confidence']))
                    : 0.85;

                $metadata = [
                    'source_type' => $source->type,
                    'source_label' => $source->label,
                    'evidence_verified' => $evidenceVerified,
                ];

                if (! $evidenceVerified) {
                    $metadata['flag'] = 'evidence not found in source';
                }

                $fact = Fact::create([
                    'project_id' => $source->project_id,
                    'source_id' => $source->id,
                    'field' => $field,
                    'value' => $value,
                    'normalized_value' => $normalized,
                    'evidence' => $evidence !== '' ? $evidence : null,
                    'metadata_json' => $metadata,
                    'source_updated_at' => $resolvedSourceDate,
                    'confidence' => $evidenceVerified ? $confidence : min($confidence, 0.45),
                    'status' => 'unverified',
                ]);

                FactAudit::create([
                    'fact_id' => $fact->id,
                    'action' => $evidenceVerified ? 'extracted' : 'flagged_unverified',
                    'old_value' => null,
                    'new_value' => $evidenceVerified
                        ? $fact->value
                        : "{$fact->value} [evidence not found in source]",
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

                $rawPrice = isset($menu['price']) ? trim((string) $menu['price']) : '';
                $price = ($rawPrice !== '' && ! in_array(strtolower($rawPrice), ['null', 'n/a', 'na', '-', 'none'], true))
                    ? mb_substr($rawPrice, 0, 64)
                    : null;

                $description = isset($menu['description']) ? trim((string) $menu['description']) : null;

                // Plain PHP deterministic confidence (never trust AI confidence).
                $confidence = $this->computeMenuConfidence($name, $price, $rawText);

                MenuItem::create([
                    'project_id' => $source->project_id,
                    'source_id' => $source->id,
                    'name' => mb_substr($name, 0, 255),
                    'price' => $price,
                    'description' => $description !== '' ? $description : null,
                    'confidence' => $confidence,
                    'confirmed' => false,
                ]);
            }
        });
    }

    public function evidenceFoundInSource(string $evidence, ?string $rawText): bool
    {
        if ($evidence === '' || $rawText === null || trim($rawText) === '') {
            return false;
        }

        $normEvidence = $this->normalizeText($evidence);
        $normRaw = $this->normalizeText($rawText);

        if ($normEvidence === '' || $normRaw === '') {
            return false;
        }

        return str_contains($normRaw, $normEvidence);
    }

    /**
     * Plain PHP menu confidence:
     * - High (0.95): both item name and price appear in source text
     * - Medium (0.65): only item name appears in source text
     * - Low (0.30): otherwise
     */
    public function computeMenuConfidence(string $name, ?string $price, ?string $rawText): float
    {
        if ($rawText === null || trim($rawText) === '') {
            return 0.30;
        }

        $normRaw = $this->normalizeText($rawText);
        $normName = $this->normalizeText($name);
        $nameFound = $normName !== '' && str_contains($normRaw, $normName);

        if (! $nameFound) {
            return 0.30;
        }

        if ($price !== null && trim($price) !== '' && preg_match('/\d/', $price) === 1) {
            $normPrice = $this->normalizeText($price);
            $priceFound = str_contains($normRaw, $normPrice);

            if (! $priceFound) {
                $numericCore = preg_replace('/[^\d.]/', '', str_replace(',', '', $price)) ?? '';
                $commaStrippedRaw = str_replace(',', '', $normRaw);
                if ($numericCore !== '' && preg_match('/(?<!\d)'.preg_quote($numericCore, '/').'(?!\d)/', $commaStrippedRaw) === 1) {
                    $priceFound = true;
                }
            }

            if ($priceFound) {
                return 0.95;
            }
        }

        return 0.65;
    }

    private function normalizeText(string $value): string
    {
        $decoded = html_entity_decode($value, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $collapsed = preg_replace('/\s+/u', ' ', trim($decoded)) ?? trim($decoded);

        return mb_strtolower($collapsed);
    }

    /**
     * Resolve ONLY a real source date (never upload/processing timestamps).
     *
     * @param  array<string, mixed>  $decoded
     */
    private function resolveRealSourceDate(array $decoded, ?CarbonInterface $explicit): ?CarbonInterface
    {
        if ($explicit !== null) {
            return $explicit;
        }

        $candidate = $decoded['_source_date'] ?? $decoded['source_date'] ?? null;
        if (! is_string($candidate) || trim($candidate) === '') {
            return null;
        }

        try {
            return Carbon::parse(trim($candidate));
        } catch (Throwable) {
            return null;
        }
    }
}
