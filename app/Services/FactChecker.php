<?php

namespace App\Services;

use App\Models\Fact;
use App\Models\FactAudit;
use App\Models\MenuItem;
use App\Models\Site;
use Illuminate\Support\Collection;

/**
 * Deterministic PHP checker for Trust Receipts.
 * Never uses AI: verifies cited fact IDs and regex-extracted claims against confirmed facts.
 */
class FactChecker
{
    /**
     * Evaluate all sections of a generated site, update section JSON statuses,
     * persist site trust_score, and record verification results in fact_audit.
     *
     * @return array{
     *   trust_score: float,
     *   verified_count: int,
     *   wording_count: int,
     *   unsupported_count: int,
     *   sections_checked: int,
     *   field_warnings: array<int, array<string, mixed>>
     * }
     */
    public function checkSite(Site $site, bool $recordAudit = true): array
    {
        $site->load(['project', 'sections']);
        $project = $site->project;

        /** @var Collection<int, Fact> $usableFacts */
        $usableFacts = $project->facts()
            ->usable()
            ->with('source')
            ->get()
            ->keyBy('id');

        /** @var Collection<int, MenuItem> $confirmedMenuItems */
        $confirmedMenuItems = $project->menuItems()
            ->confirmed()
            ->get()
            ->keyBy('id');

        $verifiedCount = 0;
        $wordingCount = 0;
        $unsupportedCount = 0;
        $flaggedForAudit = [];
        $fieldWarnings = [];

        foreach ($site->sections as $section) {
            $content = is_array($section->content_json) ? $section->content_json : [];
            $sentences = is_array($content['sentences'] ?? null) ? $content['sentences'] : [];

            $checkedSentences = [];
            foreach ($sentences as $sentence) {
                if (! is_array($sentence)) {
                    continue;
                }

                $checked = $this->checkSentence($sentence, $usableFacts, $confirmedMenuItems);
                $checkedSentences[] = $checked;

                match ($checked['status']) {
                    'verified' => $verifiedCount++,
                    'wording' => $wordingCount++,
                    'unsupported' => $unsupportedCount++,
                    default => null,
                };

                if ($checked['status'] === 'unsupported') {
                    $flaggedForAudit[] = [
                        'section_id' => $section->id,
                        'fact_id' => $checked['fact_ids'][0] ?? null,
                        'text' => $checked['text'],
                        'tokens' => $checked['unmatched_tokens'],
                    ];
                }
            }

            $sectionFieldWarnings = $this->checkStructuredFields($section->type, $content, $usableFacts, $confirmedMenuItems);
            if ($sectionFieldWarnings !== []) {
                $content['field_warnings'] = $sectionFieldWarnings;
                foreach ($sectionFieldWarnings as $fw) {
                    $fieldWarnings[] = [
                        'section_id' => $section->id,
                        'section_type' => $section->type,
                        'field' => $fw['field'],
                        'value' => $fw['value'],
                        'unmatched_tokens' => $fw['unmatched_tokens'],
                    ];
                }
            } else {
                unset($content['field_warnings']);
            }

            $content['sentences'] = $checkedSentences;
            $section->update(['content_json' => $content]);
        }

        $denominator = $verifiedCount + $unsupportedCount;
        $trustScore = $denominator > 0
            ? round(($verifiedCount / $denominator) * 100, 2)
            : 100.00;

        $site->update(['trust_score' => $trustScore]);

        if ($recordAudit) {
            foreach ($flaggedForAudit as $item) {
                $tokenInfo = $item['tokens'] !== [] ? ' [unmatched: '.implode(', ', $item['tokens']).']' : '';
                FactAudit::create([
                    'fact_id' => $item['fact_id'],
                    'site_id' => $site->id,
                    'section_id' => $item['section_id'],
                    'action' => 'claim_flagged',
                    'old_value' => null,
                    'new_value' => mb_substr($item['text'].$tokenInfo, 0, 1000),
                    'by' => 'fact_checker',
                ]);
            }

            FactAudit::create([
                'fact_id' => null,
                'site_id' => $site->id,
                'section_id' => null,
                'action' => 'trust_checked',
                'old_value' => null,
                'new_value' => "Trust Score {$trustScore}% ({$verifiedCount} verified, {$wordingCount} wording, {$unsupportedCount} unsupported)",
                'by' => 'fact_checker',
            ]);
        }

        return [
            'trust_score' => $trustScore,
            'verified_count' => $verifiedCount,
            'wording_count' => $wordingCount,
            'unsupported_count' => $unsupportedCount,
            'sections_checked' => $site->sections->count(),
            'field_warnings' => $fieldWarnings,
        ];
    }

    /**
     * Check a single sentence against usable facts and confirmed menu items.
     *
     * @param  array<string, mixed>  $sentence
     * @param  Collection<int, Fact>  $usableFacts
     * @param  Collection<int, MenuItem>  $confirmedMenuItems
     * @return array<string, mixed>
     */
    public function checkSentence(
        array $sentence,
        Collection $usableFacts,
        Collection $confirmedMenuItems
    ): array {
        $text = trim((string) ($sentence['text'] ?? ''));
        $rawFactIds = is_array($sentence['fact_ids'] ?? null) ? $sentence['fact_ids'] : [];
        $rawMenuIds = is_array($sentence['menu_item_ids'] ?? null) ? $sentence['menu_item_ids'] : [];

        $validFactIds = [];
        $hasInvalidReference = false;
        $citedEvidencePool = [];

        foreach ($rawFactIds as $id) {
            $intId = (int) $id;
            if ($intId > 0 && $usableFacts->has($intId)) {
                $validFactIds[] = $intId;
                $fact = $usableFacts->get($intId);
                $citedEvidencePool[] = $fact->value;
                if ($fact->normalized_value) {
                    $citedEvidencePool[] = $fact->normalized_value;
                }
            } else {
                $hasInvalidReference = true;
            }
        }

        $validMenuIds = [];
        foreach ($rawMenuIds as $id) {
            $intId = (int) $id;
            if ($intId > 0 && $confirmedMenuItems->has($intId)) {
                $validMenuIds[] = $intId;
                $item = $confirmedMenuItems->get($intId);
                $citedEvidencePool[] = trim($item->name.' '.($item->price ?? '').' '.($item->description ?? ''));
            } else {
                $hasInvalidReference = true;
            }
        }

        $validFactIds = array_values(array_unique($validFactIds));
        $validMenuIds = array_values(array_unique($validMenuIds));

        $tokens = $this->extractClaimTokens($text);
        $unmatchedTokens = [];

        if ($tokens !== []) {
            $corpus = implode(' | ', $citedEvidencePool);
            foreach ($tokens as $token) {
                if (! $this->tokenAppearsInCorpus($token, $corpus)) {
                    $unmatchedTokens[] = $token['raw'];
                }
            }
        }

        if ($hasInvalidReference || $unmatchedTokens !== []) {
            $status = 'unsupported';
        } elseif ($validFactIds !== [] || $validMenuIds !== []) {
            $status = 'verified';
        } else {
            $status = 'wording';
        }

        return [
            'text' => $text,
            'fact_ids' => $validFactIds,
            'menu_item_ids' => $validMenuIds,
            'status' => $status,
            'unmatched_tokens' => $unmatchedTokens,
        ];
    }

    /**
     * Check structured section fields (hours, address, phone, tagline, service cards) against all confirmed facts
     * so manual edits to structured inputs cannot silently introduce unverified numbers/claims either.
     *
     * @param  array<string, mixed>  $content
     * @param  Collection<int, Fact>  $usableFacts
     * @param  Collection<int, MenuItem>  $confirmedMenuItems
     * @return array<int, array{field: string, value: string, unmatched_tokens: array<int, string>}>
     */
    private function checkStructuredFields(
        string $sectionType,
        array $content,
        Collection $usableFacts,
        Collection $confirmedMenuItems
    ): array {
        $corpusParts = [];
        foreach ($usableFacts as $fact) {
            $corpusParts[] = $fact->value;
            if ($fact->normalized_value) {
                $corpusParts[] = $fact->normalized_value;
            }
        }
        foreach ($confirmedMenuItems as $item) {
            $corpusParts[] = trim($item->name.' '.($item->price ?? '').' '.($item->description ?? ''));
        }
        $projectCorpus = implode(' | ', $corpusParts);

        $fieldsToCheck = match ($sectionType) {
            'hero' => ['headline', 'tagline'],
            'hours_location' => ['hours', 'address'],
            'contact' => ['phone', 'whatsapp', 'email', 'website', 'instagram', 'facebook'],
            default => [],
        };

        $warnings = [];
        foreach ($fieldsToCheck as $field) {
            $val = trim((string) ($content[$field] ?? ''));
            if ($val === '') {
                continue;
            }

            $tokens = $this->extractClaimTokens($val);
            $unmatched = [];
            foreach ($tokens as $token) {
                if (! $this->tokenAppearsInCorpus($token, $projectCorpus)) {
                    $unmatched[] = $token['raw'];
                }
            }

            if ($unmatched !== []) {
                $warnings[] = [
                    'field' => $field,
                    'value' => $val,
                    'unmatched_tokens' => $unmatched,
                ];
            }
        }

        return $warnings;
    }

    /**
     * Extract typed claim tokens (emails, URLs, dates, phones, percentages, prices, ordinals, quantities)
     * masking matched spans sequentially so composite tokens are not split into sub-numbers.
     *
     * @return array<int, array{kind: string, raw: string}>
     */
    public function extractClaimTokens(string $text): array
    {
        if ($text === '') {
            return [];
        }

        $tokens = [];
        $masked = $text;

        $extractAndMask = function (string $pattern, string $kind) use (&$masked, &$tokens): void {
            if (preg_match_all($pattern, $masked, $matches)) {
                foreach ($matches[0] as $match) {
                    $raw = trim($match);
                    if ($raw !== '') {
                        $tokens[] = ['kind' => $kind, 'raw' => $raw];
                    }
                }
                $masked = preg_replace($pattern, ' ', $masked) ?? $masked;
            }
        };

        // 1. Emails
        $extractAndMask('/[A-Z0-9._%+\-]+@[A-Z0-9.\-]+\.[A-Z]{2,}/i', 'email');

        // 2. URLs
        $extractAndMask('#https?://[^\s,;\)]+#i', 'url');

        // 3. Explicit dates (e.g. 2024-11-28, 28/11/2024, 15th Jan 2020, Jan 15, 2020)
        $extractAndMask('/\b\d{4}[-\/]\d{1,2}[-\/]\d{1,2}\b/', 'date');
        $extractAndMask('/\b\d{1,2}[-\/]\d{1,2}[-\/]\d{2,4}\b/', 'date');
        $extractAndMask('/\b(?:\d{1,2}(?:st|nd|rd|th)?\s+)?(?:Jan|Feb|Mar|Apr|May|Jun|Jul|Aug|Sep|Sept|Oct|Nov|Dec)[a-z]*\s+\d{1,2}(?:st|nd|rd|th)?(?:,?\s+\d{4})?\b/i', 'date');
        $extractAndMask('/\b\d{1,2}(?:st|nd|rd|th)?\s+(?:Jan|Feb|Mar|Apr|May|Jun|Jul|Aug|Sep|Sept|Oct|Nov|Dec)[a-z]*(?:,?\s+\d{4})?\b/i', 'date');

        // 4. Phone-like sequences (7+ digits total with optional +, spaces, dashes, parens)
        if (preg_match_all('/(?<!\w)(?:\+?\d[\d\s\-().]{5,}\d)(?!\w)/', $masked, $phoneMatches)) {
            foreach ($phoneMatches[0] as $match) {
                $digits = preg_replace('/\D+/', '', $match) ?? '';
                if (strlen($digits) >= 7) {
                    $tokens[] = ['kind' => 'phone', 'raw' => trim($match)];
                    $masked = str_replace($match, ' ', $masked);
                }
            }
        }

        // 5. Percentages
        $extractAndMask('/\b\d+(?:\.\d+)?%/', 'percent');

        // 6. Currency / prices / years / ordinals / quantities (matches "₹1,500", "INR 500", "2019", "1st", "30mins")
        $extractAndMask('/(?:₹|Rs\.?|INR|USD|\$|€|£)?\s*\b\d[\d,]*(?:\.\d+)?(?:st|nd|rd|th)?\b/iu', 'number');

        return $tokens;
    }

    /**
     * @param  array{kind: string, raw: string}  $token
     */
    private function tokenAppearsInCorpus(array $token, string $corpus): bool
    {
        if ($corpus === '') {
            return false;
        }

        $raw = $token['raw'];
        $kind = $token['kind'];
        $lowerCorpus = mb_strtolower($corpus);

        if ($kind === 'email' || $kind === 'url') {
            $needle = rtrim(mb_strtolower($raw), '/');

            return str_contains($lowerCorpus, $needle);
        }

        if ($kind === 'date') {
            if (str_contains($lowerCorpus, mb_strtolower($raw))) {
                return true;
            }
            $ts = strtotime($raw);
            if ($ts !== false) {
                foreach (['Y-m-d', 'd/m/Y', 'j M Y', 'M j, Y', 'j F Y', 'F j, Y'] as $fmt) {
                    if (str_contains($lowerCorpus, strtolower(date($fmt, $ts)))) {
                        return true;
                    }
                }
            }

            return false;
        }

        if ($kind === 'phone') {
            $digits = preg_replace('/\D+/', '', $raw) ?? '';
            $corpusDigits = preg_replace('/\D+/', '', $corpus) ?? '';
            if ($digits === '' || $corpusDigits === '') {
                return false;
            }
            if (str_contains($corpusDigits, $digits)) {
                return true;
            }

            return strlen($digits) >= 10 && str_contains($corpusDigits, substr($digits, -10));
        }

        if ($kind === 'percent') {
            return preg_match('/(?<!\d)'.preg_quote(mb_strtolower($raw), '/').'/', $lowerCorpus) === 1;
        }

        // Strict boundary check on numbers/prices/years/ordinals so "15" never matches "1500".
        $numericCore = preg_replace('/[^\d.]/', '', str_replace(',', '', $raw)) ?? '';
        if ($numericCore === '') {
            return false;
        }

        $commaStrippedCorpus = str_replace(',', '', $lowerCorpus);

        return preg_match('/(?<!\d)'.preg_quote($numericCore, '/').'(?!\d)/', $commaStrippedCorpus) === 1;
    }

    /**
     * Summarize Trust Receipts counts for an existing site without re-running checks.
     *
     * @return array{trust_score: float, verified_count: int, wording_count: int, unsupported_count: int, field_warnings: array<int, array<string, mixed>>}
     */
    public function summarizeSite(Site $site): array
    {
        $site->loadMissing('sections');

        $verified = 0;
        $wording = 0;
        $unsupported = 0;
        $fieldWarnings = [];

        foreach ($site->sections as $section) {
            foreach (($section->content_json['sentences'] ?? []) as $sentence) {
                match ($sentence['status'] ?? null) {
                    'verified' => $verified++,
                    'wording' => $wording++,
                    'unsupported' => $unsupported++,
                    default => null,
                };
            }

            foreach (($section->content_json['field_warnings'] ?? []) as $fw) {
                $fieldWarnings[] = array_merge($fw, [
                    'section_id' => $section->id,
                    'section_type' => $section->type,
                ]);
            }
        }

        return [
            'trust_score' => (float) ($site->trust_score ?? 100.0),
            'verified_count' => $verified,
            'wording_count' => $wording,
            'unsupported_count' => $unsupported,
            'field_warnings' => $fieldWarnings,
        ];
    }
}
