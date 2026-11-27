<?php

namespace App\Services;

use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Single wrapper for Gemini API calls: text, JSON mode, vision/PDF, and Google Search grounding.
 */
class GeminiClient
{
    private string $apiKey;

    private string $model;

    private string $baseUrl;

    public function __construct(?string $apiKey = null, ?string $model = null, ?string $baseUrl = null)
    {
        $this->apiKey = (string) ($apiKey ?? config('services.gemini.api_key', ''));
        $this->model = (string) ($model ?? config('services.gemini.model', 'gemini-2.5-flash'));
        $this->baseUrl = rtrim((string) ($baseUrl ?? config('services.gemini.base_url', 'https://generativelanguage.googleapis.com/v1beta')), '/');
    }

    public function isConfigured(): bool
    {
        return trim($this->apiKey) !== '';
    }

    public function generateText(string $prompt, ?string $systemInstruction = null, float $temperature = 0.2): string
    {
        $payload = $this->buildPayload([
            ['text' => $prompt],
        ], $systemInstruction, [
            'temperature' => $temperature,
        ]);

        $data = $this->request($payload);

        return $this->extractText($data);
    }

    /**
     * @return array<mixed>
     */
    public function generateJson(
        string $prompt,
        ?string $systemInstruction = null,
        ?array $responseSchema = null,
        float $temperature = 0.1
    ): array {
        $generationConfig = [
            'temperature' => $temperature,
            'responseMimeType' => 'application/json',
        ];

        if ($responseSchema !== null) {
            $generationConfig['responseSchema'] = $responseSchema;
        }

        $payload = $this->buildPayload([
            ['text' => $prompt],
        ], $systemInstruction, $generationConfig);

        $data = $this->request($payload);
        $text = $this->extractText($data);

        return $this->decodeJsonText($text);
    }

    /**
     * Extract text or structured JSON directly from a PDF or image file using Gemini multimodal input.
     *
     * @return array<mixed>|string
     */
    public function extractFromMedia(
        string $absolutePath,
        string $mimeType,
        string $prompt,
        bool $expectJson = true,
        ?string $systemInstruction = null
    ): array|string {
        if (! is_file($absolutePath) || ! is_readable($absolutePath)) {
            throw new RuntimeException("Media file is not readable: {$absolutePath}");
        }

        $contents = file_get_contents($absolutePath);
        if ($contents === false) {
            throw new RuntimeException("Failed to read media file: {$absolutePath}");
        }

        $parts = [
            ['text' => $prompt],
            [
                'inline_data' => [
                    'mime_type' => $mimeType,
                    'data' => base64_encode($contents),
                ],
            ],
        ];

        $generationConfig = [
            'temperature' => 0.1,
        ];

        if ($expectJson) {
            $generationConfig['responseMimeType'] = 'application/json';
        }

        $payload = $this->buildPayload($parts, $systemInstruction, $generationConfig);
        $data = $this->request($payload, 90);
        $text = $this->extractText($data);

        return $expectJson ? $this->decodeJsonText($text) : $text;
    }

    /**
     * Execute a Gemini call with Google Search grounding enabled.
     *
     * @return array{text: string, sources: array<int, array{title: ?string, uri: ?string}>, raw: array<mixed>}
     */
    public function groundedSearch(string $query, ?string $systemInstruction = null): array
    {
        $payload = $this->buildPayload([
            ['text' => $query],
        ], $systemInstruction, [
            'temperature' => 0.1,
        ]);

        $payload['tools'] = [
            ['google_search' => new \stdClass()],
        ];

        $data = $this->request($payload, 60);
        $text = $this->extractText($data);

        $chunks = $data['candidates'][0]['groundingMetadata']['groundingChunks'] ?? [];
        $sources = [];
        foreach ($chunks as $chunk) {
            if (isset($chunk['web'])) {
                $sources[] = [
                    'title' => $chunk['web']['title'] ?? null,
                    'uri' => $chunk['web']['uri'] ?? null,
                ];
            }
        }

        return [
            'text' => $text,
            'sources' => $sources,
            'raw' => $data,
        ];
    }

    /**
     * @param  array<int, array<string, mixed>>  $parts
     * @param  array<string, mixed>  $generationConfig
     * @return array<string, mixed>
     */
    private function buildPayload(array $parts, ?string $systemInstruction, array $generationConfig): array
    {
        $payload = [
            'contents' => [
                [
                    'role' => 'user',
                    'parts' => $parts,
                ],
            ],
            'generationConfig' => $generationConfig,
        ];

        if ($systemInstruction !== null && trim($systemInstruction) !== '') {
            $payload['systemInstruction'] = [
                'parts' => [
                    ['text' => $systemInstruction],
                ],
            ];
        }

        return $payload;
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    private function request(array $payload, int $timeoutSeconds = 45): array
    {
        if (! $this->isConfigured()) {
            throw new RuntimeException('GEMINI_API_KEY is not configured.');
        }

        $endpoint = sprintf('%s/models/%s:generateContent', $this->baseUrl, $this->model);

        /** @var Response $response */
        $response = Http::timeout($timeoutSeconds)
            ->acceptJson()
            ->withHeaders([
                'x-goog-api-key' => $this->apiKey,
            ])
            ->post($endpoint, $payload);

        if ($response->failed()) {
            if ($response->status() === 429) {
                throw new RuntimeException('Gemini API rate limit reached (HTTP 429). Please wait a moment and retry — previously processed sources remain cached.');
            }
            $message = $response->json('error.message') ?? $response->body();
            throw new RuntimeException("Gemini API request failed ({$response->status()}): {$message}");
        }

        $json = $response->json();
        if (! is_array($json)) {
            throw new RuntimeException('Gemini API returned a non-JSON response.');
        }

        return $json;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function extractText(array $data): string
    {
        $parts = $data['candidates'][0]['content']['parts'] ?? [];
        $texts = [];

        foreach ($parts as $part) {
            if (isset($part['text']) && is_string($part['text'])) {
                $texts[] = $part['text'];
            }
        }

        $combined = trim(implode("\n", $texts));
        if ($combined === '') {
            throw new RuntimeException('Gemini API response contained no text output.');
        }

        return $combined;
    }

    /**
     * @return array<mixed>
     */
    private function decodeJsonText(string $text): array
    {
        $clean = trim($text);
        if (preg_match('/^```(?:json)?\s*(.*?)\s*```$/is', $clean, $matches) === 1) {
            $clean = $matches[1];
        }

        $decoded = json_decode($clean, true);
        if (json_last_error() !== JSON_ERROR_NONE || ! is_array($decoded)) {
            throw new RuntimeException('Gemini returned invalid JSON: '.json_last_error_msg());
        }

        return $decoded;
    }
}
