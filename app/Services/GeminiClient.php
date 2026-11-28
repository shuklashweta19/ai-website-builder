<?php

namespace App\Services;

use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use RuntimeException;

/**
 * Single wrapper for Gemini API calls: text, JSON mode, vision/PDF, and Google Search grounding.
 */
class GeminiClient
{
    /** @var list<int> */
    public const RETRY_DELAYS_SECONDS = [5, 15, 30];

    private string $apiKey;

    private string $model;

    private string $fallbackModel;

    private string $baseUrl;

    /** @var callable|null */
    private mixed $sleeper = null;

    private ?int $callDelaySeconds = null;

    private static ?float $lastCallTimestamp = null;

    public function __construct(
        ?string $apiKey = null,
        ?string $model = null,
        ?string $baseUrl = null,
        ?string $fallbackModel = null
    ) {
        $this->apiKey = (string) ($apiKey ?? config('services.gemini.api_key', ''));
        $this->model = (string) ($model ?? config('services.gemini.model', 'gemini-flash-lite-latest'));
        $this->fallbackModel = trim((string) ($fallbackModel ?? config('services.gemini.fallback_model', '')));
        $this->baseUrl = rtrim((string) ($baseUrl ?? config('services.gemini.base_url', 'https://generativelanguage.googleapis.com/v1beta')), '/');
    }

    public function setSleeper(?callable $sleeper): self
    {
        $this->sleeper = $sleeper;

        return $this;
    }

    public function setCallDelaySeconds(?int $seconds): self
    {
        $this->callDelaySeconds = $seconds;

        return $this;
    }

    public static function resetPacing(): void
    {
        self::$lastCallTimestamp = null;
        try {
            Cache::forget('gemini:last_call_timestamp');
        } catch (\Throwable) {
            // Ignore when cache is unavailable.
        }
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
     * Alias for generateJson().
     *
     * @param  array<string, mixed>|null  $responseSchema
     * @return array<mixed>
     */
    public function json(
        string $prompt,
        ?string $systemInstruction = null,
        ?array $responseSchema = null,
        float $temperature = 0.1
    ): array {
        return $this->generateJson($prompt, $systemInstruction, $responseSchema, $temperature);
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
            throw new RuntimeException('GEMINI_API_KEY is not configured. Add it in .env and restart the queue worker.');
        }

        $result = $this->sendWithBackoff($this->model, $payload, $timeoutSeconds);
        $response = $result['response'];
        $diag = $result['diag'];

        // If retryable 429/503 retries are exhausted on primary model, try GEMINI_FALLBACK_MODEL if configured.
        if ($diag['retryable']
            && $response->failed()
            && $this->fallbackModel !== ''
            && $this->fallbackModel !== $this->model
        ) {
            $response = $this->sendToModel($this->fallbackModel, $payload, $timeoutSeconds);
            $diag = $this->parseErrorDiagnostics($response, $payload);
            if ($response->failed()) {
                $this->logErrorResponse($this->fallbackModel, $response, $payload, $diag);
            }
        }

        if ($response->failed()) {
            $status = $response->status();
            $message = trim((string) ($diag['message'] ?? $response->body()));

            if ($status === 429) {
                if ($diag['quota_type'] === 'daily') {
                    throw new RuntimeException('Daily Gemini quota reached. Try again later or switch model.');
                }

                if ($diag['quota_type'] === 'tool_limit_zero') {
                    throw new RuntimeException(
                        'Gemini google_search grounding returned HTTP 429 (quota limit is 0 on the current plan). Configure SEARCH_PROVIDER and SEARCH_API_KEY in .env.'
                    );
                }

                $waitNote = $diag['retry_delay_seconds'] !== null
                    ? " (retryDelay: {$diag['retry_delay_seconds']}s)"
                    : '';

                throw new RuntimeException(
                    "Per-minute Gemini rate limit reached (HTTP 429){$waitNote} after retries"
                    .($this->fallbackModel !== '' ? " and fallback model ({$this->fallbackModel})" : '')
                    .'. Wait a short moment and click Retry — already-read sources stay saved.'
                );
            }

            if ($status === 503) {
                throw new RuntimeException(
                    'Gemini AI is temporarily overloaded (HTTP 503) after retries. Wait a short moment and click Retry — already-read sources stay saved.'
                );
            }

            if (in_array($status, [401, 403], true)) {
                throw new RuntimeException("Gemini API key was rejected (HTTP {$status}). Check GEMINI_API_KEY in .env and restart the worker.");
            }

            throw new RuntimeException("Gemini AI could not read this content (HTTP {$status}): {$message}");
        }

        $json = $response->json();
        if (! is_array($json)) {
            throw new RuntimeException('Gemini API returned an unexpected non-JSON response. Please click Retry.');
        }

        return $json;
    }

    /**
     * Send request with retryDelay (max 60s) when present, otherwise exponential backoff [5, 15, 30]
     * ONLY on retryable 429 (per-minute / transient) or 503. Never retry daily quota or limit=0 errors.
     *
     * @param  array<string, mixed>  $payload
     * @return array{response: Response, diag: array<string, mixed>}
     */
    private function sendWithBackoff(string $model, array $payload, int $timeoutSeconds): array
    {
        $response = $this->sendToModel($model, $payload, $timeoutSeconds);
        $diag = $this->parseErrorDiagnostics($response, $payload);

        if (! $response->failed()) {
            return ['response' => $response, 'diag' => $diag];
        }

        $this->logErrorResponse($model, $response, $payload, $diag);

        if (! $diag['retryable']) {
            return ['response' => $response, 'diag' => $diag];
        }

        foreach (self::RETRY_DELAYS_SECONDS as $fallbackWait) {
            $waitSeconds = $diag['retry_delay_seconds'] ?? $fallbackWait;
            $this->sleepSeconds(min(60, max(1, (int) $waitSeconds)));

            $response = $this->sendToModel($model, $payload, $timeoutSeconds);
            $diag = $this->parseErrorDiagnostics($response, $payload);

            if (! $response->failed()) {
                return ['response' => $response, 'diag' => $diag];
            }

            $this->logErrorResponse($model, $response, $payload, $diag);

            if (! $diag['retryable']) {
                return ['response' => $response, 'diag' => $diag];
            }
        }

        return ['response' => $response, 'diag' => $diag];
    }

    /**
     * Inspect Gemini HTTP error body for quota metric, daily vs per-minute classification, limit=0, and retryDelay.
     *
     * @param  array<string, mixed>  $payload
     * @return array{
     *     status: int,
     *     error_status: ?string,
     *     message: ?string,
     *     quota_type: string,
     *     quota_metrics: list<array<string, mixed>>,
     *     retry_delay_seconds: ?int,
     *     retryable: bool
     * }
     */
    private function parseErrorDiagnostics(Response $response, array $payload): array
    {
        $status = $response->status();
        if (! $response->failed()) {
            return [
                'status' => $status,
                'error_status' => null,
                'message' => null,
                'quota_type' => 'none',
                'quota_metrics' => [],
                'retry_delay_seconds' => null,
                'retryable' => false,
            ];
        }

        $json = $response->json();
        $error = is_array($json['error'] ?? null) ? $json['error'] : [];
        $errorStatus = isset($error['status']) ? (string) $error['status'] : null;
        $message = isset($error['message']) ? (string) $error['message'] : $response->body();
        $details = is_array($error['details'] ?? null) ? $error['details'] : [];

        $quotaMetrics = [];
        $retryDelaySeconds = null;
        $isDaily = false;
        $isPerMinute = false;
        $isZeroLimit = false;

        foreach ($details as $detail) {
            if (! is_array($detail)) {
                continue;
            }
            $type = (string) ($detail['@type'] ?? '');

            if (str_contains($type, 'RetryInfo') && isset($detail['retryDelay'])) {
                $rawDelay = (string) $detail['retryDelay'];
                if (preg_match('/(\d+(?:\.\d+)?)/', $rawDelay, $m) === 1) {
                    $retryDelaySeconds = min(60, max(1, (int) ceil((float) $m[1])));
                }
            }

            if (str_contains($type, 'QuotaFailure') && is_array($detail['violations'] ?? null)) {
                foreach ($detail['violations'] as $v) {
                    if (! is_array($v)) {
                        continue;
                    }
                    $metric = (string) ($v['quotaMetric'] ?? '');
                    $quotaId = (string) ($v['quotaId'] ?? '');
                    $quotaValue = $v['quotaValue'] ?? null;
                    $quotaMetrics[] = [
                        'quotaMetric' => $metric,
                        'quotaId' => $quotaId,
                        'quotaValue' => $quotaValue,
                        'quotaDimensions' => $v['quotaDimensions'] ?? null,
                    ];

                    $combinedQuota = strtolower($metric.' '.$quotaId);
                    if ($quotaValue !== null && (string) $quotaValue === '0') {
                        $isZeroLimit = true;
                    }
                    if (str_contains($combinedQuota, 'perday') || str_contains($combinedQuota, 'per_day') || str_contains($combinedQuota, 'daily')) {
                        $isDaily = true;
                    }
                    if (str_contains($combinedQuota, 'perminute') || str_contains($combinedQuota, 'per_minute') || str_contains($combinedQuota, 'rpm') || str_contains($combinedQuota, 'tpm')) {
                        $isPerMinute = true;
                    }
                }
            }
        }

        if ($retryDelaySeconds === null) {
            $retryAfter = trim((string) $response->header('Retry-After'));
            if ($retryAfter !== '' && ctype_digit($retryAfter)) {
                $retryDelaySeconds = min(60, max(1, (int) $retryAfter));
            }
        }

        $lowerMsg = strtolower($message);
        if (str_contains($lowerMsg, 'per day') || str_contains($lowerMsg, 'daily') || str_contains($lowerMsg, 'perday') || str_contains($lowerMsg, 'requestsperday')) {
            $isDaily = true;
        }
        if (str_contains($lowerMsg, 'per minute') || str_contains($lowerMsg, 'perminute') || str_contains($lowerMsg, 'requestsperminute')) {
            $isPerMinute = true;
        }
        if (preg_match('/limit:\s*0\b/i', $message) === 1) {
            $isZeroLimit = true;
        }

        $hasGoogleSearch = ! empty($payload['tools']);
        $quotaType = 'other';
        $retryable = false;

        if ($status === 429) {
            if ($isDaily) {
                $quotaType = 'daily';
                $retryable = false;
            } elseif ($isZeroLimit || ($hasGoogleSearch && ! $isPerMinute && $retryDelaySeconds === null && str_contains($lowerMsg, 'plan and billing'))) {
                $quotaType = 'tool_limit_zero';
                $retryable = false;
            } else {
                $quotaType = $isPerMinute || $retryDelaySeconds !== null ? 'per_minute' : 'rate_limit';
                $retryable = true;
            }
        } elseif ($status === 503) {
            $quotaType = 'overloaded';
            $retryable = true;
        }

        return [
            'status' => $status,
            'error_status' => $errorStatus,
            'message' => $message,
            'quota_type' => $quotaType,
            'quota_metrics' => $quotaMetrics,
            'retry_delay_seconds' => $retryDelaySeconds,
            'retryable' => $retryable,
        ];
    }

    /**
     * @param  array<string, mixed>  $payload
     * @param  array<string, mixed>  $diag
     */
    private function logErrorResponse(string $model, Response $response, array $payload, array $diag): void
    {
        Log::error('Gemini API request failed', [
            'model' => $model,
            'has_google_search' => ! empty($payload['tools']),
            'status' => $response->status(),
            'error_status' => $diag['error_status'],
            'error_message' => $diag['message'],
            'quota_type' => $diag['quota_type'],
            'quota_metrics' => $diag['quota_metrics'],
            'retry_delay_seconds' => $diag['retry_delay_seconds'],
            'body' => $response->json() ?? $response->body(),
        ]);
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function sendToModel(string $model, array $payload, int $timeoutSeconds): Response
    {
        $this->paceBetweenCalls();

        $endpoint = sprintf('%s/models/%s:generateContent', $this->baseUrl, $model);

        /** @var Response $response */
        $response = Http::timeout($timeoutSeconds)
            ->acceptJson()
            ->withHeaders([
                'x-goog-api-key' => $this->apiKey,
            ])
            ->post($endpoint, $payload);

        $this->recordCallTimestamp();

        return $response;
    }

    private function paceBetweenCalls(): void
    {
        $minInterval = $this->callDelaySeconds ?? (int) config('services.gemini.call_delay_seconds', 2);
        if ($minInterval <= 0) {
            return;
        }

        $last = self::$lastCallTimestamp;
        if ($last === null) {
            try {
                $cached = Cache::get('gemini:last_call_timestamp');
                if (is_numeric($cached)) {
                    $last = (float) $cached;
                }
            } catch (\Throwable) {
                $last = null;
            }
        }

        if ($last === null) {
            return;
        }

        $elapsed = microtime(true) - $last;
        if ($elapsed < $minInterval) {
            $waitSeconds = (int) max(1, ceil($minInterval - $elapsed));
            $this->sleepSeconds($waitSeconds);
        }
    }

    private function recordCallTimestamp(): void
    {
        $now = microtime(true);
        self::$lastCallTimestamp = $now;

        try {
            Cache::put('gemini:last_call_timestamp', $now, now()->addMinutes(5));
        } catch (\Throwable) {
            // Cache optional during unit tests without cache driver.
        }
    }

    private function sleepSeconds(int $seconds): void
    {
        if ($seconds <= 0) {
            return;
        }

        if ($this->sleeper !== null) {
            ($this->sleeper)($seconds);

            return;
        }

        // Avoid blocking PHPUnit test runs unless an explicit sleeper spy is attached.
        if (function_exists('app') && app()->runningUnitTests()) {
            return;
        }

        sleep($seconds);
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
