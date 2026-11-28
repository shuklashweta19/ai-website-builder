<?php

namespace Tests\Unit;

use App\Services\GeminiClient;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Tests\TestCase;

class GeminiClientTest extends TestCase
{
    public function test_throws_when_api_key_is_missing(): void
    {
        $client = new GeminiClient('', 'gemini-2.5-flash');

        $this->assertFalse($client->isConfigured());
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('GEMINI_API_KEY is not configured.');

        $client->generateText('Hello');
    }

    public function test_generate_text_sends_expected_request_and_returns_text(): void
    {
        Http::fake([
            'https://generativelanguage.googleapis.com/*' => Http::response([
                'candidates' => [
                    [
                        'content' => [
                            'parts' => [
                                ['text' => 'OK'],
                            ],
                        ],
                    ],
                ],
            ], 200),
        ]);

        $client = new GeminiClient('test-key-placeholder', 'gemini-2.5-flash');
        $result = $client->generateText('Reply with OK', 'Be concise.');

        $this->assertSame('OK', $result);

        Http::assertSent(function (Request $request): bool {
            return $request->hasHeader('x-goog-api-key', 'test-key-placeholder')
                && str_contains($request->url(), '/models/gemini-2.5-flash:generateContent')
                && ($request['systemInstruction']['parts'][0]['text'] ?? null) === 'Be concise.';
        });
    }

    public function test_generate_json_decodes_structured_response(): void
    {
        Http::fake([
            'https://generativelanguage.googleapis.com/*' => Http::response([
                'candidates' => [
                    [
                        'content' => [
                            'parts' => [
                                ['text' => '{"status":"ok","facts":[{"field":"phone","value":"+919876543210"}]}'],
                            ],
                        ],
                    ],
                ],
            ], 200),
        ]);

        $client = new GeminiClient('test-key-placeholder', 'gemini-2.5-flash');
        $result = $client->generateJson('Extract facts');

        $this->assertSame('ok', $result['status']);
        $this->assertSame('phone', $result['facts'][0]['field']);

        Http::assertSent(function (Request $request): bool {
            return ($request['generationConfig']['responseMimeType'] ?? null) === 'application/json';
        });
    }

    public function test_generate_json_throws_on_malformed_json(): void
    {
        Http::fake([
            'https://generativelanguage.googleapis.com/*' => Http::response([
                'candidates' => [
                    [
                        'content' => [
                            'parts' => [
                                ['text' => 'not valid json'],
                            ],
                        ],
                    ],
                ],
            ], 200),
        ]);

        $client = new GeminiClient('test-key-placeholder', 'gemini-2.5-flash');

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Gemini returned invalid JSON');

        $client->generateJson('Extract facts');
    }

    public function test_extract_from_media_encodes_file_as_inline_data(): void
    {
        $tempFile = tempnam(sys_get_temp_dir(), 'gem_');
        file_put_contents($tempFile, 'fake-image-bytes');

        Http::fake([
            'https://generativelanguage.googleapis.com/*' => Http::response([
                'candidates' => [
                    [
                        'content' => [
                            'parts' => [
                                ['text' => '{"items":[{"name":"Spa Massage","price":"1500"}]}'],
                            ],
                        ],
                    ],
                ],
            ], 200),
        ]);

        try {
            $client = new GeminiClient('test-key-placeholder', 'gemini-2.5-flash');
            $result = $client->extractFromMedia($tempFile, 'image/jpeg', 'Extract menu items');

            $this->assertSame('Spa Massage', $result['items'][0]['name']);

            Http::assertSent(function (Request $request): bool {
                $inline = $request['contents'][0]['parts'][1]['inline_data'] ?? null;

                return is_array($inline)
                    && $inline['mime_type'] === 'image/jpeg'
                    && $inline['data'] === base64_encode('fake-image-bytes');
            });
        } finally {
            @unlink($tempFile);
        }
    }

    public function test_grounded_search_includes_google_search_tool_and_sources(): void
    {
        Http::fake([
            'https://generativelanguage.googleapis.com/*' => Http::response([
                'candidates' => [
                    [
                        'content' => [
                            'parts' => [
                                ['text' => 'Found business details.'],
                            ],
                        ],
                        'groundingMetadata' => [
                            'groundingChunks' => [
                                ['web' => ['title' => 'Example Biz', 'uri' => 'https://example.com']],
                            ],
                        ],
                    ],
                ],
            ], 200),
        ]);

        $client = new GeminiClient('test-key-placeholder', 'gemini-2.5-flash');
        $result = $client->groundedSearch('Serene Spa Pune');

        $this->assertSame('Found business details.', $result['text']);
        $this->assertSame('https://example.com', $result['sources'][0]['uri']);

        Http::assertSent(function (Request $request): bool {
            return isset($request['tools'][0]['google_search']);
        });
    }

    public function test_retries_429_and_503_with_5s_15s_30s_backoff_and_uses_fallback_model(): void
    {
        GeminiClient::resetPacing();

        Http::fakeSequence('https://generativelanguage.googleapis.com/*')
            ->push(['error' => ['message' => 'Rate limited 1']], 429)
            ->push(['error' => ['message' => 'Unavailable 2']], 503)
            ->push(['error' => ['message' => 'Rate limited 3']], 429)
            ->push(['error' => ['message' => 'Rate limited 4']], 429)
            ->push([
                'candidates' => [[
                    'content' => ['parts' => [['text' => 'Fallback worked']]],
                ]],
            ], 200);

        $sleeps = [];
        $client = (new GeminiClient('test-key', 'gemini-flash-lite-latest', null, 'gemini-2.5-flash-lite'))
            ->setCallDelaySeconds(0)
            ->setSleeper(function (int $seconds) use (&$sleeps): void {
                $sleeps[] = $seconds;
            });

        $result = $client->generateText('Say hello');

        $this->assertSame('Fallback worked', $result);
        $this->assertSame([5, 15, 30], $sleeps);

        $sentUrls = collect(Http::recorded())->map(fn ($pair) => $pair[0]->url())->all();
        $this->assertCount(5, $sentUrls);
        $this->assertStringContainsString('/models/gemini-flash-lite-latest:generateContent', $sentUrls[0]);
        $this->assertStringContainsString('/models/gemini-flash-lite-latest:generateContent', $sentUrls[3]);
        $this->assertStringContainsString('/models/gemini-2.5-flash-lite:generateContent', $sentUrls[4]);
    }

    public function test_does_not_retry_non_rate_limit_400_error(): void
    {
        GeminiClient::resetPacing();

        Http::fakeSequence('https://generativelanguage.googleapis.com/*')
            ->push(['error' => ['message' => 'Bad request payload']], 400);

        $sleeps = [];
        $client = (new GeminiClient('test-key', 'gemini-flash-lite-latest', null, 'gemini-2.5-flash-lite'))
            ->setCallDelaySeconds(0)
            ->setSleeper(function (int $seconds) use (&$sleeps): void {
                $sleeps[] = $seconds;
            });

        try {
            $client->generateText('Bad call');
            $this->fail('Expected RuntimeException on HTTP 400.');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('HTTP 400', $e->getMessage());
            $this->assertSame([], $sleeps);
            Http::assertSentCount(1);
        }
    }

    public function test_enforces_two_second_delay_between_consecutive_gemini_calls(): void
    {
        GeminiClient::resetPacing();

        Http::fake([
            'https://generativelanguage.googleapis.com/*' => Http::response([
                'candidates' => [[
                    'content' => ['parts' => [['text' => 'OK']]],
                ]],
            ], 200),
        ]);

        $sleeps = [];
        $client = (new GeminiClient('test-key', 'gemini-flash-lite-latest'))
            ->setCallDelaySeconds(2)
            ->setSleeper(function (int $seconds) use (&$sleeps): void {
                $sleeps[] = $seconds;
            });

        $this->assertSame('OK', $client->generateText('First call'));
        $this->assertSame('OK', $client->generateText('Second call'));
        $this->assertSame([2], $sleeps);
    }

    public function test_does_not_retry_daily_quota_429_and_throws_plain_daily_message(): void
    {
        GeminiClient::resetPacing();

        Http::fake([
            'https://generativelanguage.googleapis.com/*' => Http::response([
                'error' => [
                    'code' => 429,
                    'status' => 'RESOURCE_EXHAUSTED',
                    'message' => 'Quota exceeded for GenerateRequestsPerDayPerProjectPerModel-FreeTier',
                    'details' => [[
                        '@type' => 'type.googleapis.com/google.rpc.QuotaFailure',
                        'violations' => [[
                            'quotaMetric' => 'generativelanguage.googleapis.com/generate_content_free_tier_requests',
                            'quotaId' => 'GenerateRequestsPerDayPerProjectPerModel-FreeTier',
                        ]],
                    ]],
                ],
            ], 429),
        ]);

        $sleeps = [];
        $client = (new GeminiClient('test-key', 'gemini-flash-lite-latest', null, 'gemini-2.5-flash-lite'))
            ->setCallDelaySeconds(0)
            ->setSleeper(function (int $seconds) use (&$sleeps): void {
                $sleeps[] = $seconds;
            });

        try {
            $client->generateText('Hello');
            $this->fail('Expected daily quota exception.');
        } catch (RuntimeException $e) {
            $this->assertSame('Daily Gemini quota reached. Try again later or switch model.', $e->getMessage());
            $this->assertSame([], $sleeps);
            Http::assertSentCount(1);
        }
    }

    public function test_reads_retry_delay_from_error_body_capped_at_60s(): void
    {
        GeminiClient::resetPacing();

        Http::fakeSequence('https://generativelanguage.googleapis.com/*')
            ->push([
                'error' => [
                    'code' => 429,
                    'status' => 'RESOURCE_EXHAUSTED',
                    'message' => 'Per minute quota exceeded.',
                    'details' => [
                        ['@type' => 'type.googleapis.com/google.rpc.RetryInfo', 'retryDelay' => '23s'],
                    ],
                ],
            ], 429)
            ->push([
                'error' => [
                    'code' => 429,
                    'status' => 'RESOURCE_EXHAUSTED',
                    'message' => 'Per minute quota exceeded.',
                    'details' => [
                        ['@type' => 'type.googleapis.com/google.rpc.RetryInfo', 'retryDelay' => '120s'],
                    ],
                ],
            ], 429)
            ->push([
                'candidates' => [[
                    'content' => ['parts' => [['text' => 'Recovered']]],
                ]],
            ], 200);

        $sleeps = [];
        $client = (new GeminiClient('test-key', 'gemini-flash-lite-latest'))
            ->setCallDelaySeconds(0)
            ->setSleeper(function (int $seconds) use (&$sleeps): void {
                $sleeps[] = $seconds;
            });

        $this->assertSame('Recovered', $client->generateText('Hello'));
        $this->assertSame([23, 60], $sleeps);
    }

    public function test_does_not_retry_google_search_limit_zero_429(): void
    {
        GeminiClient::resetPacing();

        Http::fake([
            'https://generativelanguage.googleapis.com/*' => Http::response([
                'error' => [
                    'code' => 429,
                    'status' => 'RESOURCE_EXHAUSTED',
                    'message' => 'You exceeded your current quota, please check your plan and billing details.',
                ],
            ], 429),
        ]);

        $sleeps = [];
        $client = (new GeminiClient('test-key', 'gemini-flash-lite-latest'))
            ->setCallDelaySeconds(0)
            ->setSleeper(function (int $seconds) use (&$sleeps): void {
                $sleeps[] = $seconds;
            });

        try {
            $client->groundedSearch('Lotus Cafe Pune');
            $this->fail('Expected google_search limit 0 exception.');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('quota limit is 0', $e->getMessage());
            $this->assertSame([], $sleeps);
            Http::assertSentCount(1);
        }
    }
}
