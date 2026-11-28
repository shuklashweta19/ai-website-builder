<?php

namespace App\Services\SourceReader;

use App\Models\Project;
use App\Models\Source;
use Illuminate\Support\Str;

class SourcePayloadFormatter
{
    /**
     * @return array<string, mixed>
     */
    public static function format(Project $project): array
    {
        $sources = $project->sources->map(function (Source $source): array {
            $reason = self::errorReason($source->error);
            $isNonRetryableQuota = str_contains(strtolower((string) $source->error), 'daily gemini quota')
                || str_contains(strtolower((string) $source->error), 'limit is 0')
                || str_contains(strtolower((string) $source->error), 'search_provider');

            $cooldownSeconds = 0;
            if ($source->status === 'failed' && ! $isNonRetryableQuota && $source->updated_at !== null) {
                $elapsed = now()->diffInSeconds($source->updated_at, absolute: true);
                if ($elapsed < 5) {
                    $cooldownSeconds = 5 - (int) $elapsed;
                }
            }

            $searchNote = is_array($source->ai_response_json)
                ? ($source->ai_response_json['search_note'] ?? null)
                : null;

            return [
                'id' => $source->id,
                'type' => $source->type,
                'label' => $source->label ?: ucfirst($source->type),
                'url' => $source->url,
                'status' => $source->status,
                'error' => self::plainLanguageError($source->error),
                'error_reason' => $source->status === 'failed' ? $reason : null,
                'note' => $source->status === 'ok' ? $searchNote : null,
                'retry_cooldown_seconds' => $cooldownSeconds,
                'raw_text_preview' => $source->raw_text ? Str::limit($source->raw_text, 220) : null,
                'has_raw_text' => filled($source->raw_text),
                'facts_count' => $source->facts_count ?? $source->facts()->count(),
                'menu_items_count' => $source->menu_items_count ?? $source->menuItems()->count(),
                'candidates_count' => $source->candidates_count ?? $source->candidates()->count(),
                'updated_at' => $source->updated_at?->toIso8601String(),
            ];
        })->values()->all();

        $counts = [
            'total' => count($sources),
            'pending' => 0,
            'processing' => 0,
            'ok' => 0,
            'blocked' => 0,
            'failed' => 0,
        ];

        foreach ($sources as $item) {
            $status = $item['status'];
            if (array_key_exists($status, $counts)) {
                $counts[$status]++;
            }
        }

        $allDone = ($counts['pending'] + $counts['processing']) === 0;

        return [
            'project' => [
                'id' => $project->id,
                'token' => $project->token,
                'business_name' => $project->business_name,
                'city' => $project->city,
                'status' => $project->status,
            ],
            'counts' => $counts,
            'all_done' => $allDone,
            'sources' => $sources,
        ];
    }

    private static function plainLanguageError(?string $error): ?string
    {
        if ($error === null || trim($error) === '') {
            return null;
        }

        $lower = strtolower($error);

        if (str_contains($lower, 'daily gemini quota')) {
            return 'Daily Gemini quota reached. Try again later or switch model.';
        }

        if (str_contains($lower, 'limit is 0') || str_contains($lower, 'google_search grounding')) {
            return 'Google Search grounding returned HTTP 429 (limit of 0 on this plan). Set SEARCH_PROVIDER (serper or tavily) and SEARCH_API_KEY instead.';
        }

        if (str_contains($lower, '429') || str_contains($lower, 'rate limit') || str_contains($lower, 'quota')) {
            return 'Per-minute Gemini rate limit reached (HTTP 429). Wait a few seconds and click Retry — previously extracted sources stay saved.';
        }

        if (str_contains($lower, '503') || str_contains($lower, 'unavailable') || str_contains($lower, 'overloaded')) {
            return 'Google Gemini was temporarily busy (HTTP 503). Wait a few seconds and click Retry to try again.';
        }

        if (str_contains($lower, 'curl error 28') || str_contains($lower, 'timed out')) {
            return 'This page or AI request took too long to respond and timed out. Check the link or click Retry.';
        }

        return $error;
    }

    private static function errorReason(?string $error): ?string
    {
        if ($error === null || trim($error) === '') {
            return null;
        }

        $lower = strtolower($error);

        if (str_contains($lower, 'daily gemini quota') || str_contains($lower, 'per day') || str_contains($lower, 'requestsperday')) {
            return 'Reason: Daily Gemini quota exhausted (not retryable).';
        }

        if (str_contains($lower, 'limit is 0') || str_contains($lower, 'google_search grounding')) {
            return 'Reason: google_search tool has a quota limit of 0 on this plan.';
        }

        if (str_contains($lower, '429') || str_contains($lower, 'per-minute') || str_contains($lower, 'rate limit') || str_contains($lower, 'quota')) {
            if (preg_match('/retryDelay:\s*(\d+s)/i', $error, $m) === 1) {
                return "Reason: Per-minute Gemini rate limit (retryDelay: {$m[1]}).";
            }

            return 'Reason: Per-minute Gemini rate limit (RPM/TPM).';
        }

        if (str_contains($lower, '503') || str_contains($lower, 'overloaded')) {
            return 'Reason: Temporary Gemini server overload (HTTP 503).';
        }

        if (str_contains($lower, 'search_provider') || str_contains($lower, 'search_api_key')) {
            return 'Reason: SEARCH_PROVIDER / SEARCH_API_KEY missing in .env.';
        }

        return null;
    }
}
