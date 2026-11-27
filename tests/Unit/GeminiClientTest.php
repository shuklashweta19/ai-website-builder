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
}
