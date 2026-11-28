<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use RuntimeException;

class WebSearchClient
{
    private string $provider;

    private string $apiKey;

    public function __construct(?string $provider = null, ?string $apiKey = null)
    {
        $this->provider = strtolower(trim((string) ($provider ?? config('services.search.provider', ''))));
        $this->apiKey = trim((string) ($apiKey ?? config('services.search.api_key', '')));
    }

    public function provider(): string
    {
        return $this->provider;
    }

    public function isConfigured(): bool
    {
        return in_array($this->provider, ['serper', 'tavily'], true) && $this->apiKey !== '';
    }

    /**
     * Query the configured web search API (Serper or Tavily) and return up to $limit normalized results.
     *
     * @return list<array{title: string, snippet: string, url: string}>
     */
    public function search(string $query, int $limit = 8): array
    {
        $query = trim($query);
        if ($query === '') {
            return [];
        }

        if (! in_array($this->provider, ['serper', 'tavily'], true)) {
            throw new RuntimeException('Web search provider is not configured. Set SEARCH_PROVIDER to "serper" or "tavily" in .env.');
        }

        if ($this->apiKey === '') {
            throw new RuntimeException('SEARCH_API_KEY is not configured. Add your Serper or Tavily API key in .env.');
        }

        $limit = max(1, min(10, $limit));

        return match ($this->provider) {
            'serper' => $this->searchSerper($query, $limit),
            'tavily' => $this->searchTavily($query, $limit),
        };
    }

    /**
     * @return list<array{title: string, snippet: string, url: string}>
     */
    private function searchSerper(string $query, int $limit): array
    {
        $response = Http::timeout(20)
            ->acceptJson()
            ->withHeaders([
                'X-API-KEY' => $this->apiKey,
            ])
            ->post('https://google.serper.dev/search', [
                'q' => $query,
                'num' => $limit,
            ]);

        if ($response->failed()) {
            Log::error('Serper web search API failed', [
                'status' => $response->status(),
                'body' => $response->json() ?? $response->body(),
            ]);

            throw new RuntimeException("Serper search failed (HTTP {$response->status()}). Check SEARCH_API_KEY or wait a moment before retrying.");
        }

        $items = $response->json('organic');
        if (! is_array($items)) {
            return [];
        }

        return $this->normalizeResults($items, 'title', 'snippet', 'link', $limit);
    }

    /**
     * @return list<array{title: string, snippet: string, url: string}>
     */
    private function searchTavily(string $query, int $limit): array
    {
        $response = Http::timeout(20)
            ->acceptJson()
            ->post('https://api.tavily.com/search', [
                'api_key' => $this->apiKey,
                'query' => $query,
                'max_results' => $limit,
                'search_depth' => 'basic',
            ]);

        if ($response->failed()) {
            Log::error('Tavily web search API failed', [
                'status' => $response->status(),
                'body' => $response->json() ?? $response->body(),
            ]);

            throw new RuntimeException("Tavily search failed (HTTP {$response->status()}). Check SEARCH_API_KEY or wait a moment before retrying.");
        }

        $items = $response->json('results');
        if (! is_array($items)) {
            return [];
        }

        return $this->normalizeResults($items, 'title', 'content', 'url', $limit);
    }

    /**
     * @param  array<int, mixed>  $items
     * @return list<array{title: string, snippet: string, url: string}>
     */
    private function normalizeResults(array $items, string $titleKey, string $snippetKey, string $urlKey, int $limit): array
    {
        $results = [];

        foreach ($items as $item) {
            if (! is_array($item)) {
                continue;
            }

            $title = trim((string) ($item[$titleKey] ?? ''));
            $snippet = trim((string) ($item[$snippetKey] ?? ''));
            $url = trim((string) ($item[$urlKey] ?? ''));

            if ($title === '' && $snippet === '') {
                continue;
            }

            $results[] = [
                'title' => $title,
                'snippet' => $snippet,
                'url' => $url,
            ];

            if (count($results) >= $limit) {
                break;
            }
        }

        return $results;
    }
}
