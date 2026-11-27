<?php

namespace App\Services\SourceReader;

use App\Models\Candidate;
use App\Models\Source;
use App\Services\FactExtractor;
use App\Services\GeminiClient;

class SearchReader
{
    public function __construct(
        private readonly GeminiClient $gemini,
        private readonly FactExtractor $extractor
    ) {}

    public function read(Source $source): void
    {
        if (is_array($source->ai_response_json) && isset($source->ai_response_json['candidates'])) {
            $decoded = $source->ai_response_json;
            $groundingSources = $decoded['_grounding_sources'] ?? [];
        } else {
            if (! $this->gemini->isConfigured()) {
                $source->update([
                    'status' => 'failed',
                    'error' => 'GEMINI_API_KEY is not configured for Google Business / web search yet.',
                ]);

                return;
            }

            $project = $source->project;
            $query = trim(($project?->business_name ?? '').' '.($project?->city ?? ''));
            if (! empty($source->url)) {
                $query .= " (Google Business link: {$source->url})";
            }

            $grounding = $this->gemini->groundedSearch(
                "Find public business listing details for: {$query}. List up to 5 matching businesses with exact name, street address, phone number, website/listing URL, hours, and services."
            );

            $rawText = $grounding['text'];
            $source->update(['raw_text' => $rawText]);

            $structuredPrompt = implode("\n", [
                'From the grounded search notes below, extract up to 5 candidate business listings and any factual details.',
                'Golden Rule: Never invent phone numbers, addresses, or URLs not present in the search notes.',
                'Return strictly JSON with keys:',
                '- "candidates": array of { "name": string, "address": string|null, "phone": string|null, "url": string|null }',
                '- "facts": array of { "field": string, "value": string, "evidence": string, "confidence": number }',
                '- "menu_items": array',
                '',
                "SEARCH NOTES:\n{$rawText}",
            ]);

            $decoded = $this->gemini->generateJson($structuredPrompt);
            $groundingSources = $grounding['sources'] ?? [];
            $decoded['_grounding_sources'] = $groundingSources;
            $source->update(['ai_response_json' => $decoded]);
        }

        Candidate::query()->where('source_id', $source->id)->delete();
        foreach (($decoded['candidates'] ?? []) as $candidate) {
            if (! is_array($candidate) || empty($candidate['name'])) {
                continue;
            }

            Candidate::create([
                'project_id' => $source->project_id,
                'source_id' => $source->id,
                'name' => mb_substr(trim((string) $candidate['name']), 0, 255),
                'address' => isset($candidate['address']) ? trim((string) $candidate['address']) : null,
                'phone' => isset($candidate['phone']) ? mb_substr(trim((string) $candidate['phone']), 0, 64) : null,
                'url' => isset($candidate['url']) ? mb_substr(trim((string) $candidate['url']), 0, 2048) : null,
                'meta_json' => $groundingSources,
                'selected' => false,
            ]);
        }

        $this->extractor->persistExtraction($source, $decoded);

        $source->update([
            'status' => 'ok',
            'error' => null,
        ]);
    }
}
