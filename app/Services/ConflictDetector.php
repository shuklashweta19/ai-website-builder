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
        'state',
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
     * Known bare state / UT / country names that must never be stored as full street addresses.
     *
     * @var array<int, string>
     */
    private const BARE_STATES = [
        'andhra pradesh', 'arunachal pradesh', 'assam', 'bihar', 'chhattisgarh', 'goa', 'gujarat',
        'haryana', 'himachal pradesh', 'jharkhand', 'karnataka', 'kerala', 'madhya pradesh',
        'maharashtra', 'manipur', 'meghalaya', 'mizoram', 'nagaland', 'odisha', 'orissa',
        'punjab', 'rajasthan', 'sikkim', 'tamil nadu', 'telangana', 'tripura', 'uttar pradesh',
        'uttarakhand', 'west bengal', 'delhi', 'new delhi', 'chandigarh', 'puducherry',
        'jammu and kashmir', 'ladakh', 'india',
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

    public static function isBareRegionAddress(string $value, ?string $projectCity = null): bool
    {
        $clean = preg_replace('/[^\p{L}\p{N}\s,]/u', ' ', mb_strtolower(trim($value))) ?? '';
        $clean = preg_replace('/\s+/', ' ', str_replace(',', ' ', $clean)) ?? '';
        $clean = trim($clean);

        if ($clean === '') {
            return true;
        }

        // Any digit (house/plot/floor/pincode) or street-level indicator qualifies as a real address.
        if (preg_match('/\d/', $clean) === 1) {
            return false;
        }

        if (preg_match('/\b(road|rd|street|st|lane|ln|marg|chowk|nagar|colony|park|sector|phase|block|floor|shop|suite|plot|flat|apt|opp|opposite|near|beside|behind|plaza|complex|mall|tower|building|bldg|avenue|ave|drive|dr|cross|circle|square|highway|layout|ext|extension|junction|vihar|puram|enclave|market|bazaar|bazar)\b/i', $clean) === 1) {
            return false;
        }

        if (in_array($clean, self::BARE_STATES, true)) {
            return true;
        }

        if ($projectCity !== null && $projectCity !== '') {
            $normCity = trim(mb_strtolower($projectCity));
            if ($clean === $normCity || str_contains($clean, $normCity)) {
                $parts = array_values(array_filter(explode(' ', $clean)));
                $remaining = array_diff($parts, explode(' ', $normCity));
                $remainingStr = implode(' ', $remaining);
                if ($remainingStr === '' || in_array($remainingStr, self::BARE_STATES, true)) {
                    return true;
                }
            }
        }

        $wordCount = count(array_filter(explode(' ', $clean)));

        return $wordCount <= 2;
    }

    public static function classifyRegionField(string $value, ?string $projectCity = null): string
    {
        $clean = preg_replace('/\s+/', ' ', mb_strtolower(trim($value))) ?? '';

        if (in_array($clean, self::BARE_STATES, true)) {
            return 'state';
        }

        if ($projectCity !== null && trim(mb_strtolower($projectCity)) === $clean) {
            return 'city';
        }

        return 'city';
    }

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

            // Exclude bare region-only address facts if any legacy/external rows exist.
            if ($field === 'address') {
                $specificAddresses = $fieldFacts->reject(
                    fn (Fact $f): bool => self::isBareRegionAddress($f->value, $project->city)
                );
                if ($specificAddresses->isNotEmpty()) {
                    $fieldFacts = $specificAddresses;
                }
            }

            $grouped = $fieldFacts->groupBy(function (Fact $fact) use ($field): string {
                return $fact->normalized_value ?: self::normalize($field, $fact->value);
            });

            if ($grouped->count() <= 1) {
                continue;
            }

            // Merge/drop vaguer values when one normalized value fully contains the other.
            if (! in_array($field, ['phone', 'whatsapp', 'email'], true)) {
                $grouped = $this->mergeContainedGroups($grouped);
                if ($grouped->count() <= 1) {
                    continue;
                }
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
                $debate = $this->scoreCandidate($groupFacts->all(), $field, (string) $normalized);

                /** @var Fact $representative */
                $representative = $groupFacts->sortByDesc(function (Fact $f): float {
                    return ($f->confidence ?? 0.5)
                        + ($f->evidence ? 0.2 : 0.0)
                        + (mb_strlen($f->value) * 0.001);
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
                        'freshness_at' => $fact->source_updated_at?->toIso8601String(),
                        'freshness_human' => $fact->source_updated_at
                            ? $fact->source_updated_at->diffForHumans()
                            : 'Freshness: unknown',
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
     * If one normalized value fully contains another (e.g. "maharashtra" inside
     * "123 fc road pune maharashtra"), keep the more specific one and merge the vaguer one.
     *
     * @param  \Illuminate\Support\Collection<string, \Illuminate\Support\Collection<int, Fact>>  $grouped
     * @return \Illuminate\Support\Collection<string, \Illuminate\Support\Collection<int, Fact>>
     */
    private function mergeContainedGroups($grouped)
    {
        $keys = $grouped->keys()->map(fn ($k) => (string) $k)->all();
        usort($keys, fn (string $a, string $b): int => mb_strlen($b) <=> mb_strlen($a));

        $merged = [];
        foreach ($keys as $key) {
            $group = $grouped->get($key);
            if (! $group) {
                continue;
            }

            $containedIn = null;
            if (mb_strlen($key) >= 3) {
                foreach (array_keys($merged) as $longerKey) {
                    if ($longerKey !== $key && str_contains($longerKey, $key)) {
                        $containedIn = $longerKey;
                        break;
                    }
                }
            }

            if ($containedIn !== null) {
                $merged[$containedIn] = $merged[$containedIn]->merge($group);
            } else {
                $merged[$key] = $group;
            }
        }

        return collect($merged);
    }

    /**
     * Deterministic Live Fact Debate score (0-100). Advisory suggestion only.
     * Freshness is scored ONLY when a real source date exists (never upload/processing time).
     *
     * @param  array<int, Fact>  $facts
     * @return array{total: int, breakdown: array<string, int>, freshest_human: string}
     */
    private function scoreCandidate(array $facts, string $field, string $normalizedValue): array
    {
        $distinctSources = collect($facts)
            ->map(fn (Fact $f): string => $f->source_id ? "s:{$f->source_id}" : "u:{$f->id}")
            ->unique()
            ->count();

        $corroboration = min(30, $distinctSources * 15);

        $authorityWeights = [
            'user_provided' => 20,
            'pasted' => 19,
            'voice' => 18,
            'website' => 18,
            'pdf' => 17,
            'image' => 15,
            'search' => 13,
            'social' => 10,
        ];

        $authority = 10;
        $hasVerifiedEvidence = false;
        $confidenceSum = 0.0;
        $freshest = null;
        $bestDisplay = '';

        foreach ($facts as $fact) {
            $key = $fact->status === 'user_provided' ? 'user_provided' : ($fact->source?->type ?? 'website');
            $authority = max($authority, $authorityWeights[$key] ?? 12);

            $flaggedUnverified = ($fact->metadata_json['flag'] ?? null) === 'evidence not found in source';
            if (! $flaggedUnverified && (! empty($fact->evidence) || ! empty($fact->source?->raw_text))) {
                $hasVerifiedEvidence = true;
            }

            $confidenceSum += (float) ($fact->confidence ?? 0.75);

            if (mb_strlen($fact->value) > mb_strlen($bestDisplay)) {
                $bestDisplay = $fact->value;
            }

            // Strictly use real source date only (never upload/processing timestamps).
            $ts = $fact->source_updated_at;
            if ($ts instanceof CarbonInterface && ($freshest === null || $ts->greaterThan($freshest))) {
                $freshest = $ts;
            }
        }

        // Freshness: 0 points + "Freshness: unknown" when no real source date exists.
        $freshness = 0;
        if ($freshest instanceof CarbonInterface) {
            $days = $freshest->diffInDays(now());
            $freshness = match (true) {
                $days <= 30 => 15,
                $days <= 180 => 10,
                $days <= 365 => 6,
                default => 3,
            };
        }

        $avgConfidence = count($facts) > 0 ? ($confidenceSum / count($facts)) : 0.75;
        $evidencePoints = ($hasVerifiedEvidence ? 8 : 0) + (int) round($avgConfidence * 7);
        $evidencePoints = min(15, $evidencePoints);

        $specificity = $this->scoreSpecificity($field, $bestDisplay ?: $normalizedValue);

        $total = min(100, $corroboration + $authority + $freshness + $evidencePoints + $specificity);

        return [
            'total' => $total,
            'breakdown' => [
                'corroboration' => $corroboration,
                'authority' => $authority,
                'freshness' => $freshness,
                'evidence' => $evidencePoints,
                'specificity' => $specificity,
            ],
            'freshest_human' => $freshest ? $freshest->diffForHumans() : 'Freshness: unknown',
        ];
    }

    /**
     * Deterministic specificity score (0-20) so richer values score higher than vague ones.
     */
    private function scoreSpecificity(string $field, string $value): int
    {
        $trimmed = trim($value);
        if ($trimmed === '') {
            return 0;
        }

        $words = count(array_filter(preg_split('/\s+/', $trimmed) ?: []));
        $len = mb_strlen($trimmed);

        if ($field === 'address') {
            $score = 0;
            if (preg_match('/\d/', $trimmed) === 1) {
                $score += 6;
            }
            if (preg_match('/\b(road|rd|street|st|lane|ln|marg|chowk|nagar|colony|park|sector|phase|block|floor|shop|near|opp|plaza|complex|tower)\b/i', $trimmed) === 1) {
                $score += 6;
            }
            if ($words >= 4) {
                $score += 4;
            }
            if ($len >= 22) {
                $score += 4;
            }

            return min(20, $score);
        }

        if (in_array($field, ['phone', 'whatsapp'], true)) {
            $digits = preg_replace('/\D+/', '', $trimmed) ?? '';
            $score = strlen($digits) >= 10 ? 12 : 5;
            if (str_starts_with($trimmed, '+')) {
                $score += 8;
            }

            return min(20, $score);
        }

        if ($field === 'hours') {
            $score = 4;
            if (preg_match('/\d{1,2}(?::\d{2})?\s*(?:am|pm)/i', $trimmed) === 1) {
                $score += 8;
            }
            if (preg_match('/\b(mon|tue|wed|thu|fri|sat|sun|daily|monday|tuesday|wednesday|thursday|friday|saturday|sunday)\b/i', $trimmed) === 1) {
                $score += 8;
            }

            return min(20, $score);
        }

        if (in_array($field, ['website', 'instagram', 'facebook'], true)) {
            $score = str_starts_with(strtolower($trimmed), 'http') ? 10 : 5;
            $path = parse_url($trimmed, PHP_URL_PATH);
            if (is_string($path) && strlen(trim($path, '/')) > 0) {
                $score += 10;
            }

            return min(20, $score);
        }

        return min(20, ($words * 3) + ($len >= 24 ? 5 : 0));
    }

    private function fallbackEvidence(Fact $fact): ?string
    {
        if (($fact->metadata_json['flag'] ?? null) === 'evidence not found in source') {
            return null;
        }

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
