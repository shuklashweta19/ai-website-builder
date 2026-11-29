<?php

namespace App\Services\SourceReader;

use App\Models\Project;
use App\Models\Source;
use App\Support\FriendlyError;
use Illuminate\Support\Str;

class SourcePayloadFormatter
{
    /**
     * @return array<string, mixed>
     */
    public static function format(Project $project): array
    {
        $sources = $project->sources->map(function (Source $source): array {
            $friendly = $source->status === 'failed'
                ? FriendlyError::forSource($source->error, $source->type, $source->label)
                : ($source->status === 'blocked'
                    ? FriendlyError::forSource($source->error, $source->type, $source->label)
                    : ['message' => null, 'reason' => null, 'retryable' => false]);

            $cooldownSeconds = 0;
            if ($source->status === 'failed' && $friendly['retryable'] && $source->updated_at !== null) {
                $elapsed = now()->diffInSeconds($source->updated_at, absolute: true);
                if ($elapsed < 5) {
                    $cooldownSeconds = 5 - (int) $elapsed;
                }
            }

            $searchNote = is_array($source->ai_response_json)
                ? ($source->ai_response_json['search_note'] ?? null)
                : null;
            $skippedSearch = is_array($source->ai_response_json)
                && (bool) ($source->ai_response_json['skipped_search'] ?? false);

            return [
                'id' => $source->id,
                'type' => $source->type,
                'label' => $source->label ?: ucfirst($source->type),
                'url' => $source->url,
                'status' => $source->status,
                'skipped' => $skippedSearch,
                'error' => $friendly['message'],
                'error_reason' => $source->status === 'failed' ? $friendly['reason'] : null,
                'note' => $source->status === 'ok' ? $searchNote : null,
                'retry_cooldown_seconds' => $cooldownSeconds,
                'raw_text_preview' => $source->raw_text && ! $skippedSearch ? Str::limit($source->raw_text, 220) : null,
                'has_raw_text' => filled($source->raw_text) && ! $skippedSearch,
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
}
