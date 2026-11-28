<?php

namespace App\Services\SourceReader;

use App\Models\Source;
use App\Services\FactExtractor;
use App\Services\GeminiClient;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use GuzzleHttp\Client;
use GuzzleHttp\Exception\GuzzleException;
use Throwable;

class WebsiteReader
{
    public function __construct(
        private readonly GeminiClient $gemini,
        private readonly FactExtractor $extractor,
        private readonly ?Client $httpClient = null
    ) {}

    public function read(Source $source): void
    {
        if (empty($source->url) || ! filter_var($source->url, FILTER_VALIDATE_URL)) {
            $source->update([
                'status' => 'failed',
                'error' => 'The provided website URL is invalid.',
            ]);

            return;
        }

        $rawText = $source->raw_text;
        $realSourceDate = null;

        if (empty($rawText)) {
            $fetched = $this->fetchAndClean($source->url);
            if ($fetched['error'] !== null) {
                $source->update([
                    'status' => 'failed',
                    'error' => $fetched['error'],
                ]);

                return;
            }

            $rawText = $fetched['text'];
            $realSourceDate = $fetched['source_date'];
            $source->update(['raw_text' => $rawText]);
        }

        if (! $this->gemini->isConfigured()) {
            $source->update([
                'status' => 'failed',
                'error' => 'Website text was fetched, but GEMINI_API_KEY is not configured for fact extraction.',
            ]);

            return;
        }

        $this->extractor->extractFromText($rawText, $source, "Website URL: {$source->url}", $realSourceDate);

        $source->update([
            'status' => 'ok',
            'error' => null,
        ]);
    }

    /**
     * @return array{text: ?string, error: ?string, source_date: ?CarbonInterface}
     */
    private function fetchAndClean(string $url): array
    {
        $client = $this->httpClient ?? new Client([
            'timeout' => 15,
            'connect_timeout' => 10,
            'allow_redirects' => ['max' => 5, 'track_redirects' => true],
            'http_errors' => false,
            'headers' => [
                'User-Agent' => 'Mozilla/5.0 (compatible; AIWebsiteBuilderBot/1.0; +https://localhost)',
                'Accept' => 'text/html,application/xhtml+xml,text/plain;q=0.9,*/*;q=0.8',
            ],
        ]);

        try {
            $response = $client->request('GET', $url);
        } catch (GuzzleException $e) {
            return [
                'text' => null,
                'error' => 'Could not reach the website: '.$e->getMessage(),
                'source_date' => null,
            ];
        }

        $status = $response->getStatusCode();
        if ($status >= 400) {
            return [
                'text' => null,
                'error' => "Website returned HTTP {$status} and could not be read automatically.",
                'source_date' => null,
            ];
        }

        $contentType = strtolower($response->getHeaderLine('Content-Type'));
        if ($contentType !== '' && ! str_contains($contentType, 'text/') && ! str_contains($contentType, 'html') && ! str_contains($contentType, 'xml')) {
            return [
                'text' => null,
                'error' => "Unsupported website content type ({$contentType}).",
                'source_date' => null,
            ];
        }

        $html = (string) $response->getBody();
        $cleanText = $this->stripHtmlToText($html);

        if (mb_strlen($cleanText) < 40) {
            return [
                'text' => null,
                'error' => 'The website returned too little readable text (it may require JavaScript or block bots).',
                'source_date' => null,
            ];
        }

        $sourceDate = $this->extractRealDate($response->getHeaderLine('Last-Modified'), $html, $cleanText);

        return [
            'text' => mb_substr($cleanText, 0, 25000),
            'error' => null,
            'source_date' => $sourceDate,
        ];
    }

    private function extractRealDate(string $lastModified, string $html, string $cleanText): ?CarbonInterface
    {
        if (trim($lastModified) !== '') {
            try {
                return Carbon::parse(trim($lastModified));
            } catch (Throwable) {
            }
        }

        if (preg_match('/(?:article:modified_time|og:updated_time|dateModified)["\']?\s*(?:content=|:)\s*["\']([^"\']+)["\']/i', $html, $m) === 1) {
            try {
                return Carbon::parse(trim($m[1]));
            } catch (Throwable) {
            }
        }

        if (preg_match('/(?:©|Copyright)\s*(20\d{2})\b/iu', $cleanText, $m) === 1) {
            return Carbon::create((int) $m[1], 1, 1);
        }

        return null;
    }

    private function stripHtmlToText(string $html): string
    {
        $withoutNoise = preg_replace([
            '#<script\b[^>]*>.*?</script>#is',
            '#<style\b[^>]*>.*?</style>#is',
            '#<noscript\b[^>]*>.*?</noscript>#is',
            '#<svg\b[^>]*>.*?</svg>#is',
        ], ' ', $html) ?? $html;

        $text = strip_tags($withoutNoise);
        $text = html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $text = preg_replace('/[ \t]+/', ' ', $text) ?? $text;
        $text = preg_replace('/\R{2,}/', "\n", $text) ?? $text;

        return trim($text);
    }
}
