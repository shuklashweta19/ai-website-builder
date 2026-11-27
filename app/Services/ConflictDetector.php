<?php

namespace App\Services;

use App\Models\Fact;
use App\Models\Project;
use Carbon\CarbonInterface;
use libphonenumber\NumberParseException;
use libphonenumber\PhoneNumberFormat;
use libphonenumber\PhoneNumberUtil;

class ConflictDetector
{
    /**
     * Single-value fields where multiple distinct normalized values represent a conflict.
     *
     * @var array<int, string>
     */
    public const CONFLICT_FIELDS = [
        'business_name',
        'city',
        'phone',
        'whatsapp',
        'email',
        'address',
        'hours',
        'website',
        'instagram',
        'facebook',
        'tagline',
    ];

    /**
     * Fields allowed to keep both primary & secondary values during conflict resolution.
     *
     * @var array<int, string>
     */
    public const MULTI_ALLOWED_FIELDS = [
        'phone',
        'whatsapp',
        'hours',
        'email',
    ];

    /**
     * Essential fields checked for missing-information prompts.
     *
     * @var array<string, array{label: string, hint: string, placeholder: string}>
     */
    public const EXPECTED_FIELDS = [
        'phone' => [
            'label' => 'Primary phone number',
            'hint' => 'Used for the Call button and Contact section.',
            'placeholder' => '+91 98765 43210',
        ],
        'address' => [
            'label' => 'Business address',
            'hint' => 'Shown in Hours & Location with a Maps link.',
            'placeholder' => '12 MG Road, Koregaon Park, Pune',
        ],
        'hours' => [
            'label' => 'Opening hours',
            'hint' => 'Let visitors know when you are open.',
            'placeholder' => 'Tue–Sun, 10:00 AM – 8:00 PM',
        ],
        'about' => [
            'label' => 'About your business',
            'hint' => '2–3 true sentences describing what makes your business special.',
            'placeholder' => 'Family-owned wellness studio offering Ayurvedic massages since 2018.',
        ],
        'service' => [
            'label' => 'Key service or offering',
            'hint' => 'Add a primary service so the Services section can be populated.',
            'placeholder' => 'Deep Tissue Massage (60 mins)',
        ],
        'email' => [
            'label' => 'Contact email',
            'hint' => 'Optional public email for customer inquiries.',
            'placeholder' => 'hello@yourbusiness.com',
        ],
        'whatsapp' => [
            'label' => 'WhatsApp number',
            'hint' => 'Enables a WhatsApp button in Hero & Contact.',
            'placeholder' => '+91 98765 43210',
        ],
    ];

    public static function normalize(string $field, string $value): string
    {
        $field = strtolower(trim($field));
        $trimmed = trim($value);

        if ($trimmed === '') {
            return '';
        }

        if (in_array($field, ['phone', 'whatsapp'], true)) {
            return self::normalizePhone($trimmed);
        }

        if ($field === 'email') {
            return mb_strtolower($trimmed);
        }

        if (in_array($field, ['website', 'instagram', 'facebook'], true)) {
            return self::normalizeUrl($trimmed);
        }

        if ($field === 'address') {
            $clean = preg_replace('/[^\p{L}\p{N}\s,]/u', ' ', mb_strtolower($trimmed)) ?? mb_strtolower($trimmed);
            $clean = preg_replace('/\s+/', ' ', str_replace(',', ' ', $clean)) ?? $clean;

            return mb_substr(trim($clean), 0, 512);
        }

        $collapsed = preg_replace('/\s+/', ' ', mb_strtolower($trimmed)) ?? mb_strtolower($trimmed);

        return mb_substr($collapsed, 0, 512);
    }

    private static function normalizePhone(string $value): string
    {
        try {
            $util = PhoneNumberUtil::getInstance();
            $parsed = $util->parse($value, 'IN');
            if ($util->isPossibleNumber($parsed)) {
                return $util->format($parsed, PhoneNumberFormat::E164);
            }
        } catch (NumberParseException) {
            // Fall back to digit normalization below.
        }

        $digits = preg_replace('/\D+/', '', $value) ?? '';
        if (strlen($digits) === 10) {
            return '+91'.$digits;
        }

        return $digits !== '' ? '+'.$digits : mb_strtolower($value);
    }

    private static function normalizeUrl(string $value): string
    {
        $candidate = preg_match('#^https?://#i', $value) ? $value : 'https://'.$value;
        $parts = parse_url($candidate);
        if (! is_array($parts) || empty($parts['host'])) {
            return mb_substr(mb_strtolower($value), 0, 512);
        }

        $host = preg_replace('/^www\./i', '', strtolower($parts['host'])) ?? strtolower($parts['host']);
        $path = rtrim(strtolower($parts['path'] ?? ''), '/');

        return mb_substr($host.$path, 0, 512);
    }

    /**
     * Detect conflicts across non-rejected facts and compute Live Fact Debate scores.
     *
     * @return array<int, array<string, mixed>>
     */
    public function detectConflicts(Project $project): array
    {
        $facts = $project->facts()
            ->with('source')
            ->where('status', '!=', 'rejected')
            ->orderBy('id')
            ->get();

        $conflicts = [];

        foreach (self::CONFLICT_FIELDS as $field) {
            $fieldFacts = $facts->where('field', $field);
            if ($fieldFacts->isEmpty()) {
                continue;
            }

            $grouped = $fieldFacts->groupBy(function (Fact $fact) use ($field): string {
                return $fact->normalized_value ?: self::normalize($field, $fact->value);
            });

            if ($grouped->count() <= 1) {
                continue;
            }

            // If every fact in this field was explicitly marked resolved via "Keep both", do not block.
            $allMarkedResolved = $fieldFacts->every(function (Fact $fact): bool {
                return ($fact->metadata_json['conflict_resolved'] ?? false) === true;
            });

            if ($allMarkedResolved) {
                continue;
            }

            $candidates = [];
            foreach ($grouped as $normalized => $groupFacts) {
                $debate = $this->scoreCandidate($groupFacts->all());

                /** @var Fact $representative */
                $representative = $groupFacts->sortByDesc(function (Fact $f): float {
                    return ($f->confidence ?? 0.5) + ($f->evidence ? 0.2 : 0.0);
                })->first();

                $sources = $groupFacts->map(function (Fact $fact): array {
                    return [
                        'fact_id' => $fact->id,
                        'source_id' => $fact->source_id,
                        'label' => $fact->source?->label ?? ($fact->status === 'user_provided' ? 'Owner input' : 'Source'),
                        'type' => $fact->source?->type ?? 'user_provided',
                        'url' => $fact->source?->url,
                        'value' => $fact->value,
                        'evidence' => $fact->evidence ?: $this->fallbackEvidence($fact),
                        'confidence' => $fact->confidence,
                        'freshness_at' => ($fact->source_updated_at ?? $fact->updated_at)?->toIso8601String(),
                        'freshness_human' => ($fact->source_updated_at ?? $fact->updated_at)?->diffForHumans() ?? 'Recently',
                    ];
                })->values()->all();

                $candidates[] = [
                    'normalized_value' => (string) $normalized,
                    'display_value' => $representative->value,
                    'representative_fact_id' => $representative->id,
                    'corroboration_count' => $groupFacts->pluck('source_id')->filter()->unique()->count() ?: $groupFacts->count(),
                    'fact_count' => $groupFacts->count(),
                    'evidence_score' => $debate['total'],
                    'score_breakdown' => $debate['breakdown'],
                    'freshest_human' => $debate['freshest_human'],
                    'primary_evidence' => $sources[0]['evidence'] ?? null,
                    'sources' => $sources,
                    'is_suggested' => false,
                ];
            }

            usort($candidates, fn (array $a, array $b): int => $b['evidence_score'] <=> $a['evidence_score']);

            if ($candidates !== []) {
                $candidates[0]['is_suggested'] = true;
            }

            $conflicts[] = [
                'field' => $field,
                'field_label' => ucfirst(str_replace('_', ' ', $field)),
                'allow_both' => in_array($field, self::MULTI_ALLOWED_FIELDS, true),
                'candidates' => $candidates,
            ];
        }

        return $conflicts;
    }

    /**
     * Deterministic Live Fact Debate score (0-100). Advisory suggestion only.
     *
     * @param  array<int, Fact>  $facts
     * @return array{total: int, breakdown: array<string, int>, freshest_human: string}
     */
    private function scoreCandidate(array $facts): array
    {
        $distinctSources = collect($facts)
            ->map(fn (Fact $f): string => $f->source_id ? "s:{$f->source_id}" : "u:{$f->id}")
            ->unique()
            ->count();

        $corroboration = min(35, $distinctSources * 18);

        $authorityWeights = [
            'user_provided' => 25,
            'pasted' => 24,
            'voice' => 23,
            'website' => 22,
            'pdf' => 21,
            'image' => 18,
            'search' => 16,
            'social' => 12,
        ];

        $authority = 12;
        $hasEvidence = false;
        $confidenceSum = 0.0;
        $freshest = null;

        foreach ($facts as $fact) {
            $key = $fact->status === 'user_provided' ? 'user_provided' : ($fact->source?->type ?? 'website');
            $authority = max($authority, $authorityWeights[$key] ?? 14);

            if (! empty($fact->evidence) || ! empty($fact->source?->raw_text)) {
                $hasEvidence = true;
            }

            $confidenceSum += (float) ($fact->confidence ?? 0.75);

            $ts = $fact->source_updated_at ?? $fact->source?->updated_at ?? $fact->updated_at;
            if ($ts instanceof CarbonInterface && ($freshest === null || $ts->greaterThan($freshest))) {
                $freshest = $ts;
            }
        }

        $freshness = 8;
        if ($freshest instanceof CarbonInterface) {
            $days = $freshest->diffInDays(now());
            $freshness = match (true) {
                $days <= 7 => 20,
                $days <= 30 => 15,
                $days <= 180 => 10,
                default => 6,
            };
        }

        $avgConfidence = count($facts) > 0 ? ($confidenceSum / count($facts)) : 0.75;
        $evidencePoints = ($hasEvidence ? 10 : 3) + (int) round($avgConfidence * 10);
        $evidencePoints = min(20, $evidencePoints);

        $total = min(100, $corroboration + $authority + $freshness + $evidencePoints);

        return [
            'total' => $total,
            'breakdown' => [
                'corroboration' => $corroboration,
                'authority' => $authority,
                'freshness' => $freshness,
                'evidence' => $evidencePoints,
            ],
            'freshest_human' => $freshest?->diffForHumans() ?? 'Recently',
        ];
    }

    private function fallbackEvidence(Fact $fact): ?string
    {
        $raw = $fact->source?->raw_text;
        if (! $raw) {
            return null;
        }

        return mb_substr(trim($raw), 0, 180);
    }

    /**
     * @return array<string, array{label: string, hint: string, placeholder: string}>
     */
    public function missingFields(Project $project): array
    {
        $present = $project->facts()
            ->where('status', '!=', 'rejected')
            ->pluck('field')
            ->unique()
            ->all();

        $skipped = $project->chosen_candidate_json['skipped_fields'] ?? [];
        if (! is_array($skipped)) {
            $skipped = [];
        }

        $missing = [];
        foreach (self::EXPECTED_FIELDS as $field => $meta) {
            if (! in_array($field, $present, true) && ! in_array($field, $skipped, true)) {
                $missing[$field] = $meta;
            }
        }

        return $missing;
    }

    /**
     * Deterministic gate preventing generation until conflicts and candidate selection are resolved.
     *
     * @return array{
     *   can_generate: bool,
     *   needs_candidate_selection: bool,
     *   unresolved_conflicts_count: int,
     *   unconfirmed_menu_items_count: int,
     *   blockers: array<int, string>
     * }
     */
    public function readiness(Project $project): array
    {
        $candidateCount = $project->candidates()->count();
        $hasSelectedCandidate = $project->candidates()->where('selected', true)->exists();
        $needsCandidate = $candidateCount > 0 && ! $hasSelectedCandidate;

        $conflicts = $this->detectConflicts($project);
        $conflictsCount = count($conflicts);
        $unconfirmedMenuCount = $project->menuItems()->where('confirmed', false)->count();

        $blockers = [];
        if ($needsCandidate) {
            $blockers[] = 'Select which business listing matches yours.';
        }
        if ($conflictsCount > 0) {
            $blockers[] = $conflictsCount === 1
                ? 'Resolve 1 conflicting fact before generating.'
                : "Resolve {$conflictsCount} conflicting facts before generating.";
        }

        return [
            'can_generate' => $blockers === [],
            'needs_candidate_selection' => $needsCandidate,
            'unresolved_conflicts_count' => $conflictsCount,
            'unconfirmed_menu_items_count' => $unconfirmedMenuCount,
            'blockers' => $blockers,
        ];
    }
}
