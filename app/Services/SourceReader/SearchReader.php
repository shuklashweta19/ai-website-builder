<?php

namespace App\Services\SourceReader;

use App\Models\Candidate;
use App\Models\Source;
use App\Services\FactExtractor;
use App\Services\GeminiClient;
use App\Services\WebSearchClient;

class SearchReader
{
    public function __construct(
        private readonly GeminiClient $gemini,
        private readonly FactExtractor $extractor,
        private readonly ?WebSearchClient $webSearch = null
    ) {}

    public function read(Source $source): void
    {
        if (is_array($source->ai_response_json) && isset($source->ai_response_json['candidates'])) {
            $decoded = $source->ai_response_json;
            $metaSources = $decoded['_search_results'] ?? ($decoded['_grounding_sources'] ?? []);
        } else {
            $webSearch = $this->webSearch ?? app(WebSearchClient::class);
            $project = $source->project;
            $query = trim(($project?->business_name ?? '').' '.($project?->city ?? ''));
            if ($query === '') {
                $query = trim((string) ($source->label ?: 'business'));
            }

            if ($webSearch->isConfigured()) {
                $results = $webSearch->search($query, 8);
                if ($results === []) {
                    Candidate::query()->where('source_id', $source->id)->delete();

                    $source->update([
                        'raw_text' => "Web search for \"{$query}\" returned 0 results.",
                        'ai_response_json' => [
                            'candidates' => [],
                            'facts' => [],
                            'menu_items' => [],
                            '_search_results' => [],
                            'search_note' => 'No matching public listings were found for this search query.',
                        ],
                        'status' => 'ok',
                        'error' => null,
                    ]);

                    return;
                }

                $lines = [];
                foreach ($results as $idx => $item) {
                    $num = $idx + 1;
                    $lines[] = "[{$num}] Title: {$item['title']}\nURL: {$item['url']}\nSnippet: {$item['snippet']}";
                }
                $rawText = implode("\n\n", $lines);
                $source->update(['raw_text' => $rawText]);

                if (! $this->gemini->isConfigured()) {
                    $source->update([
                        'status' => 'failed',
                        'error' => 'GEMINI_API_KEY is not configured to parse search results.',
                    ]);

                    return;
                }

                $structuredPrompt = implode("\n", [
                    'Extract candidate business listings and verifiable business facts found ONLY in the search results below.',
                    'Golden Rules:',
                    '- Return null for any field not explicitly present in the text. Never guess or invent.',
                    '- Include the exact source "url" from the result for each candidate.',
                    'Return strictly a JSON object with keys:',
                    '- "candidates": array of { "name": string, "address": string|null, "phone": string|null, "url": string|null }',
                    '- "facts": array of { "field": string, "value": string, "evidence": string, "confidence": number }',
                    '- "menu_items": array',
                    '',
                    "SEARCH RESULTS:\n{$rawText}",
                ]);

                $decoded = $this->gemini->json($structuredPrompt);
                $metaSources = $results;
                $decoded['_search_results'] = $results;
                $source->update(['ai_response_json' => $decoded]);
            } elseif (config('services.gemini.grounding_fallback', false)) {
                if (! $this->gemini->isConfigured()) {
                    $source->update([
                        'status' => 'failed',
                        'error' => 'GEMINI_API_KEY is not configured for Google Business / web search fallback.',
                    ]);

                    return;
                }

                $groundingQuery = $query;
                if (! empty($source->url)) {
                    $groundingQuery .= " (Google Business link: {$source->url})";
                }

                $grounding = $this->gemini->groundedSearch(
                    "Find public business listing details for: {$groundingQuery}. List up to 5 matching businesses with exact name, street address, phone number, website/listing URL, hours, and services."
                );

                $rawText = $grounding['text'];
                $source->update(['raw_text' => $rawText]);

                $structuredPrompt = implode("\n", [
                    'From the grounded search notes below, extract up to 5 candidate business listings and any factual details.',
                    'Return null for any field not present in the text. Never guess.',
                    'Return strictly JSON with keys:',
                    '- "candidates": array of { "name": string, "address": string|null, "phone": string|null, "url": string|null }',
                    '- "facts": array of { "field": string, "value": string, "evidence": string, "confidence": number }',
                    '- "menu_items": array',
                    '',
                    "SEARCH NOTES:\n{$rawText}",
                ]);

                $decoded = $this->gemini->json($structuredPrompt);
                $metaSources = $grounding['sources'] ?? [];
                $decoded['_grounding_sources'] = $metaSources;
                $source->update(['ai_response_json' => $decoded]);
            } else {
                $source->update([
                    'raw_text' => 'Online search skipped because web search is not enabled.',
                    'ai_response_json' => [
                        'candidates' => [],
                        'facts' => [],
                        'menu_items' => [],
                        '_search_results' => [],
                        'skipped_search' => true,
                        'search_note' => 'We skipped the online search this time. Adding your website or Google Maps link helps us find more.',
                    ],
                    'status' => 'ok',
                    'error' => null,
                ]);

                return;
            }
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
                'address' => isset($candidate['address']) && trim((string) $candidate['address']) !== '' ? trim((string) $candidate['address']) : null,
                'phone' => isset($candidate['phone']) && trim((string) $candidate['phone']) !== '' ? mb_substr(trim((string) $candidate['phone']), 0, 64) : null,
                'url' => isset($candidate['url']) && trim((string) $candidate['url']) !== '' ? mb_substr(trim((string) $candidate['url']), 0, 2048) : null,
                'meta_json' => $metaSources,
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
