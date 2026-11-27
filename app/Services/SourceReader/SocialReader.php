<?php

namespace App\Services\SourceReader;

use App\Models\Source;
use App\Services\FactExtractor;
use App\Services\GeminiClient;
use GuzzleHttp\Client;
use GuzzleHttp\Exception\GuzzleException;

class SocialReader
{
    private const BLOCKED_PATTERNS = [
        'log in to continue',
        'you must log in',
        'create an account',
        'login • instagram',
        'log into facebook',
        'join instagram',
    ];

    public function __construct(
        private readonly GeminiClient $gemini,
        private readonly FactExtractor $extractor,
        private readonly ?Client $httpClient = null
    ) {}

    public function read(Source $source): void
    {
        // If the user already submitted the paste fallback, extract directly from their pasted text.
        if (! empty($source->raw_text)) {
            if ($this->gemini->isConfigured()) {
                $this->extractor->extractFromText($source->raw_text, $source, 'Owner-pasted social profile details');
            }

            $source->update([
                'status' => 'ok',
                'error' => null,
            ]);

            return;
        }

        if (empty($source->url) || ! filter_var($source->url, FILTER_VALIDATE_URL)) {
            $source->update([
                'status' => 'failed',
                'error' => 'The social profile URL is invalid.',
            ]);

            return;
        }

        $client = $this->httpClient ?? new Client([
            'timeout' => 12,
            'connect_timeout' => 8,
            'allow_redirects' => ['max' => 5, 'track_redirects' => true],
            'http_errors' => false,
            'headers' => [
                'User-Agent' => 'Mozilla/5.0 (compatible; AIWebsiteBuilderBot/1.0)',
            ],
        ]);

        try {
            $response = $client->request('GET', $source->url);
        } catch (GuzzleException $e) {
            $this->markBlocked($source, 'Could not access this social page directly ('.$e->getMessage().'). Paste your bio or page details below instead.');

            return;
        }

        $status = $response->getStatusCode();
        $redirects = $response->getHeader('X-Guzzle-Redirect-History');
        $redirectString = strtolower(implode(' ', $redirects));
        $body = (string) $response->getBody();
        $plain = trim(preg_replace('/\s+/', ' ', html_entity_decode(strip_tags(preg_replace('#<(script|style)\b[^>]*>.*?</\1>#is', ' ', $body) ?? $body))) ?? '');
        $lowerPlain = strtolower($plain);

        $redirectedToLogin = str_contains($redirectString, 'login') || str_contains($redirectString, 'accounts/login');
        $matchedWall = false;
        foreach (self::BLOCKED_PATTERNS as $pattern) {
            if (str_contains($lowerPlain, $pattern)) {
                $matchedWall = true;
                break;
            }
        }

        if (in_array($status, [401, 403, 429, 999], true) || $status >= 400 || $redirectedToLogin || $matchedWall || mb_strlen($plain) < 250) {
            $this->markBlocked(
                $source,
                "{$source->label} blocks automated reading or requires login. Paste your bio, services, and contact details below so we only use real info."
            );

            return;
        }

        $text = mb_substr($plain, 0, 15000);
        $source->update(['raw_text' => $text]);

        if (! $this->gemini->isConfigured()) {
            $source->update([
                'status' => 'failed',
                'error' => 'Social page text was fetched, but GEMINI_API_KEY is not configured for fact extraction.',
            ]);

            return;
        }

        $this->extractor->extractFromText($text, $source, "Social profile: {$source->url}");
        $source->update([
            'status' => 'ok',
            'error' => null,
        ]);
    }

    private function markBlocked(Source $source, string $message): void
    {
        $source->update([
            'status' => 'blocked',
            'error' => $message,
        ]);
    }
}
