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
            return [
                'id' => $source->id,
                'type' => $source->type,
                'label' => $source->label ?: ucfirst($source->type),
                'url' => $source->url,
                'status' => $source->status,
                'error' => $source->error,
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
}
