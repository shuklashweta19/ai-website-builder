<?php

namespace Tests\Feature;

use App\Jobs\ReadSourceJob;
use App\Models\Project;
use App\Models\Source;
use App\Services\FactExtractor;
use App\Services\GeminiClient;
use App\Services\SourceReader\PdfImageReader;
use App\Services\SourceReader\SearchReader;
use App\Services\SourceReader\SocialReader;
use App\Services\SourceReader\WebsiteReader;
use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Psr7\Response as GuzzleResponse;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class IntakeAndSourcesTest extends TestCase
{
    use DatabaseTransactions;

    public function test_intake_form_renders_and_stores_project_and_dispatches_jobs(): void
    {
        Queue::fake();
        Storage::fake('local');

        $this->get('/')->assertOk()->assertSee("Let's get your", false)->assertSee('What happens next');

        $pdf = UploadedFile::fake()->create('menu.pdf', 200, 'application/pdf');
        $img = UploadedFile::fake()->image('front.jpg', 600, 400);

        $response = $this->post('/projects', [
            'business_name' => 'Serene Lotus Spa',
            'city' => 'Pune',
            'website_url' => 'serenespa.example.com',
            'instagram_url' => 'https://instagram.com/serenespa',
            'facebook_url' => 'https://facebook.com/serenespa',
            'google_business_url' => 'https://maps.google.com/?cid=123',
            'pasted_text' => 'Open daily 10am to 8pm.',
            'files' => [$pdf, $img],
        ]);

        $project = Project::query()->where('business_name', 'Serene Lotus Spa')->firstOrFail();
        $response->assertRedirect(route('projects.sources', $project->token));

        $this->assertSame('reading', $project->status);
        $this->assertCount(7, $project->sources);

        $pdfSource = $project->sources()->where('type', 'pdf')->firstOrFail();
        Storage::disk('local')->assertExists($pdfSource->path);
        $this->assertStringStartsWith("projects/{$project->id}/", $pdfSource->path);

        $websiteSource = $project->sources()->where('type', 'website')->firstOrFail();
        $this->assertSame('https://serenespa.example.com', $websiteSource->url);

        Queue::assertPushed(ReadSourceJob::class, 7);
    }

    public function test_intake_rejects_oversized_or_unsupported_files(): void
    {
        $badFile = UploadedFile::fake()->create('archive.zip', 100, 'application/zip');
        $hugePdf = UploadedFile::fake()->create('huge.pdf', 11000, 'application/pdf');

        $this->post('/projects', [
            'business_name' => 'Serene Lotus Spa',
            'files' => [$badFile, $hugePdf],
        ])->assertSessionHasErrors(['files.0', 'files.1']);
    }

    public function test_sources_status_endpoint_returns_live_counts_and_sources(): void
    {
        $project = Project::create([
            'business_name' => 'Test Bakery',
            'city' => 'Mumbai',
            'status' => 'reading',
        ]);

        Source::create([
            'project_id' => $project->id,
            'type' => 'website',
            'label' => 'testbakery.in',
            'url' => 'https://testbakery.in',
            'status' => 'ok',
        ]);

        Source::create([
            'project_id' => $project->id,
            'type' => 'social',
            'label' => 'Instagram',
            'url' => 'https://instagram.com/testbakery',
            'status' => 'blocked',
            'error' => 'Instagram blocks automated reading.',
        ]);

        $this->get(route('projects.sources', $project->token))
            ->assertOk()
            ->assertSee('Test Bakery');

        $this->getJson(route('projects.sources.status', $project->token))
            ->assertOk()
            ->assertJsonPath('counts.total', 2)
            ->assertJsonPath('counts.ok', 1)
            ->assertJsonPath('counts.blocked', 1)
            ->assertJsonPath('all_done', true);
    }

    public function test_sources_screen_shows_plain_language_429_error_and_retry_cooldown(): void
    {
        $project = Project::create([
            'business_name' => 'Retry Test Kitchen',
            'status' => 'review',
        ]);

        $failed = Source::create([
            'project_id' => $project->id,
            'type' => 'search',
            'label' => 'Google web search',
            'status' => 'failed',
            'error' => 'Gemini API rate limit reached (HTTP 429)',
        ]);

        $this->get(route('projects.sources', $project->token))
            ->assertOk()
            ->assertSee('Getting to know your business')
            ->assertSee('Check what we found')
            ->assertSee('Needs a quick look')
            ->assertSee('Retry');

        $statusRes = $this->getJson(route('projects.sources.status', $project->token))
            ->assertOk()
            ->assertJsonPath('sources.0.id', $failed->id);

        $errorMsg = $statusRes->json('sources.0.error');
        $this->assertSame("We're a little busy right now. Please try again in a minute. Everything you've added is safe.", $errorMsg);
        $this->assertGreaterThanOrEqual(1, $statusRes->json('sources.0.retry_cooldown_seconds'));

        // Social blocked, unreadable PDF, and generic error all produce jargon-free FriendlyError messages.
        $social = Source::create([
            'project_id' => $project->id,
            'type' => 'social',
            'label' => 'Instagram',
            'status' => 'blocked',
            'error' => 'Instagram blocks automated reading.',
        ]);
        $pdf = Source::create([
            'project_id' => $project->id,
            'type' => 'pdf',
            'label' => 'menu.pdf',
            'status' => 'failed',
            'error' => 'Uploaded file is empty or unreadable (HTTP 400 JSON error).',
        ]);
        $generic = Source::create([
            'project_id' => $project->id,
            'type' => 'website',
            'label' => 'weird.in',
            'status' => 'failed',
            'error' => 'Unhandled SQLSTATE stack trace exception.',
        ]);

        $res2 = $this->getJson(route('projects.sources.status', $project->token))->assertOk();
        $this->assertSame("Instagram doesn't let us read this page. Paste your bio below and we'll use that instead.", $res2->json('sources.1.error'));
        $this->assertSame("We couldn't read this file clearly. Try a sharper photo or type the details below.", $res2->json('sources.2.error'));
        $this->assertSame('Something went wrong on our side. Please try again.', $res2->json('sources.3.error'));
    }

    public function test_web_search_client_serper_tavily_empty_results_and_disabled_grounding_fallback(): void
    {
        $project = Project::create([
            'business_name' => 'Kaveri Sweets',
            'city' => 'Pune',
            'status' => 'reading',
        ]);
        $source = Source::create([
            'project_id' => $project->id,
            'type' => 'search',
            'label' => 'Google web search',
            'status' => 'pending',
        ]);

        // 1. Default when search API is unconfigured: quietly skips without failing or touching Gemini grounding.
        config()->set('services.search.provider', null);
        config()->set('services.search.api_key', null);
        config()->set('services.gemini.grounding_fallback', false);

        Http::fake(['*' => Http::response([], 500)]);

        $gemini = new GeminiClient('test-gemini-key', 'gemini-flash-lite-latest');
        $reader = new SearchReader($gemini, new FactExtractor($gemini));
        $reader->read($source);

        $source->refresh();
        $this->assertSame('ok', $source->status);
        $this->assertNull($source->error);
        $this->assertSame('We skipped the online search this time. Adding your website or Google Maps link helps us find more.', $source->ai_response_json['search_note'] ?? null);
        Http::assertNothingSent();

        // 2. Configured Tavily returning 0 results marks source "ok" with 0 candidates and a non-error note.
        $emptySource = Source::create([
            'project_id' => $project->id,
            'type' => 'search',
            'label' => 'Empty search',
            'status' => 'pending',
        ]);
        config()->set('services.search.provider', 'tavily');
        config()->set('services.search.api_key', 'tavily-key');

        Http::swap(new \Illuminate\Http\Client\Factory());
        Http::fake([
            'https://api.tavily.com/search' => Http::response(['results' => []], 200),
        ]);

        (new SearchReader($gemini, new FactExtractor($gemini)))->read($emptySource);
        $emptySource->refresh();
        $this->assertSame('ok', $emptySource->status);
        $this->assertNull($emptySource->error);
        $this->assertSame(0, $emptySource->candidates()->count());
        $this->assertSame('No matching public listings were found for this search query.', $emptySource->ai_response_json['search_note'] ?? null);

        // 3. Configured Serper passes only search snippets to Gemini::json and saves candidate URLs.
        $serperSource = Source::create([
            'project_id' => $project->id,
            'type' => 'search',
            'label' => 'Serper search',
            'status' => 'pending',
        ]);
        config()->set('services.search.provider', 'serper');
        config()->set('services.search.api_key', 'serper-key');

        Http::swap(new \Illuminate\Http\Client\Factory());
        Http::fake([
            'https://google.serper.dev/search' => Http::response([
                'organic' => [
                    ['title' => 'Kaveri Sweets Pune', 'snippet' => 'JM Road, Pune. Call 020-25551234.', 'link' => 'https://kaverisweets.in'],
                ],
            ], 200),
            'https://generativelanguage.googleapis.com/*' => Http::response([
                'candidates' => [[
                    'content' => ['parts' => [[
                        'text' => json_encode([
                            'candidates' => [
                                ['name' => 'Kaveri Sweets Pune', 'address' => 'JM Road, Pune', 'phone' => null, 'url' => 'https://kaverisweets.in'],
                            ],
                            'facts' => [],
                            'menu_items' => [],
                        ]),
                    ]]],
                ]],
            ], 200),
        ]);

        (new SearchReader($gemini, new FactExtractor($gemini)))->read($serperSource);
        $serperSource->refresh();
        $this->assertSame('ok', $serperSource->status);
        $candidate = $serperSource->candidates()->firstOrFail();
        $this->assertSame('Kaveri Sweets Pune', $candidate->name);
        $this->assertNull($candidate->phone);
        $this->assertSame('https://kaverisweets.in', $candidate->url);
    }

    public function test_pdf_image_reader_extracts_facts_and_handles_unreadable_files(): void
    {
        Storage::fake('local');

        $project = Project::create(['business_name' => 'Lotus Cafe', 'status' => 'reading']);
        Storage::disk('local')->put("projects/{$project->id}/menu.png", base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+a8b0AAAAASUVORK5CYII='));
        Storage::disk('local')->put("projects/{$project->id}/empty.pdf", '');

        $goodSource = Source::create([
            'project_id' => $project->id,
            'type' => 'image',
            'label' => 'menu.png',
            'path' => "projects/{$project->id}/menu.png",
            'status' => 'pending',
        ]);

        $emptySource = Source::create([
            'project_id' => $project->id,
            'type' => 'pdf',
            'label' => 'empty.pdf',
            'path' => "projects/{$project->id}/empty.pdf",
            'status' => 'pending',
        ]);

        Http::fake([
            'https://generativelanguage.googleapis.com/*' => Http::response([
                'candidates' => [[
                    'content' => ['parts' => [[
                        'text' => json_encode([
                            'unreadable' => false,
                            'unreadable_reason' => null,
                            'raw_text' => 'Lotus Cafe Filter Coffee Rs 80',
                            'facts' => [
                                ['field' => 'phone', 'value' => '+91 98765 43210', 'confidence' => 0.95],
                            ],
                            'menu_items' => [
                                ['name' => 'Filter Coffee', 'price' => 'Rs 80', 'description' => 'Hot brew', 'confidence' => 0.9],
                            ],
                        ]),
                    ]]],
                ]],
            ], 200),
        ]);

        $gemini = new GeminiClient('test-key', 'gemini-2.5-flash');
        $extractor = new FactExtractor($gemini);
        $reader = new PdfImageReader($gemini, $extractor);

        $reader->read($goodSource);
        $goodSource->refresh();

        $this->assertSame('ok', $goodSource->status);
        $this->assertSame(1, $goodSource->facts()->count());
        $this->assertSame(1, $goodSource->menuItems()->count());

        $reader->read($emptySource);
        $emptySource->refresh();

        $this->assertSame('failed', $emptySource->status);
        $this->assertNotEmpty($emptySource->error);
    }

    public function test_website_reader_strips_html_extracts_facts_and_handles_http_errors(): void
    {
        $project = Project::create(['business_name' => 'Green Yoga', 'status' => 'reading']);

        $okSource = Source::create([
            'project_id' => $project->id,
            'type' => 'website',
            'label' => 'greenyoga.example',
            'url' => 'https://greenyoga.example',
            'status' => 'pending',
        ]);

        $badSource = Source::create([
            'project_id' => $project->id,
            'type' => 'website',
            'label' => 'broken.example',
            'url' => 'https://broken.example',
            'status' => 'pending',
        ]);

        $mock = new MockHandler([
            new GuzzleResponse(200, ['Content-Type' => 'text/html'], '<html><head><style>body{}</style><script>alert(1)</script></head><body><h1>Green Yoga Studio</h1><p>Daily Hatha &amp; Vinyasa classes in Pune. Call +91 98220 11223.</p></body></html>'),
            new GuzzleResponse(503, ['Content-Type' => 'text/html'], 'Service Unavailable'),
        ]);
        $guzzle = new Client(['handler' => HandlerStack::create($mock), 'http_errors' => false]);

        Http::fake([
            'https://generativelanguage.googleapis.com/*' => Http::response([
                'candidates' => [[
                    'content' => ['parts' => [[
                        'text' => json_encode([
                            'facts' => [
                                ['field' => 'phone', 'value' => '+91 98220 11223', 'confidence' => 0.99],
                            ],
                            'menu_items' => [],
                        ]),
                    ]]],
                ]],
            ], 200),
        ]);

        $gemini = new GeminiClient('test-key', 'gemini-2.5-flash');
        $reader = new WebsiteReader($gemini, new FactExtractor($gemini), $guzzle);

        $reader->read($okSource);
        $okSource->refresh();
        $this->assertSame('ok', $okSource->status);
        $this->assertStringContainsString('Green Yoga Studio', (string) $okSource->raw_text);
        $this->assertStringNotContainsString('alert(1)', (string) $okSource->raw_text);
        $this->assertSame(1, $okSource->facts()->count());

        $reader->read($badSource);
        $badSource->refresh();
        $this->assertSame('failed', $badSource->status);
        $this->assertStringContainsString('HTTP 503', (string) $badSource->error);
    }

    public function test_social_reader_marks_blocked_and_paste_fallback_extracts_facts(): void
    {
        Queue::fake();

        $project = Project::create(['business_name' => 'Petal Florist', 'status' => 'reading']);
        $socialSource = Source::create([
            'project_id' => $project->id,
            'type' => 'social',
            'label' => 'Instagram',
            'url' => 'https://instagram.com/petalflorist',
            'status' => 'pending',
        ]);

        $mock = new MockHandler([
            new GuzzleResponse(403, ['Content-Type' => 'text/html'], 'Forbidden'),
        ]);
        $guzzle = new Client(['handler' => HandlerStack::create($mock), 'http_errors' => false]);
        $gemini = new GeminiClient('test-key', 'gemini-2.5-flash');

        $socialReader = new SocialReader($gemini, new FactExtractor($gemini), $guzzle);
        $socialReader->read($socialSource);
        $socialSource->refresh();

        $this->assertSame('blocked', $socialSource->status);

        $this->postJson(route('projects.sources.paste', [$project->token, $socialSource->id]), [
            'raw_text' => 'Fresh flower bouquets in Koregaon Park. Call +91 98111 22334.',
        ])->assertOk();

        $socialSource->refresh();
        $this->assertSame('pending', $socialSource->status);
        Queue::assertPushed(ReadSourceJob::class);

        Http::fake([
            'https://generativelanguage.googleapis.com/*' => Http::response([
                'candidates' => [[
                    'content' => ['parts' => [[
                        'text' => json_encode([
                            'facts' => [
                                ['field' => 'phone', 'value' => '+91 98111 22334', 'confidence' => 0.96],
                            ],
                            'menu_items' => [],
                        ]),
                    ]]],
                ]],
            ], 200),
        ]);

        $socialReader->read($socialSource);
        $socialSource->refresh();

        $this->assertSame('ok', $socialSource->status);
        $this->assertSame(1, $socialSource->facts()->count());
    }

    public function test_read_source_job_handles_unsupported_type_and_updates_project_status_and_retry(): void
    {
        Queue::fake();

        $project = Project::create(['business_name' => 'Aura Clinic', 'status' => 'reading']);
        $unsupported = Source::create([
            'project_id' => $project->id,
            'type' => 'tiktok_unsupported',
            'label' => 'TikTok',
            'status' => 'pending',
        ]);

        $gemini = new GeminiClient('', 'gemini-2.5-flash');
        $extractor = new FactExtractor($gemini);

        $job = new ReadSourceJob($unsupported->id);
        $job->handle(
            new PdfImageReader($gemini, $extractor),
            new WebsiteReader($gemini, $extractor),
            new SocialReader($gemini, $extractor),
            new SearchReader($gemini, $extractor),
            $extractor,
            $gemini
        );

        $unsupported->refresh();
        $project->refresh();

        $this->assertSame('failed', $unsupported->status);
        $this->assertStringContainsString('Unsupported source type', (string) $unsupported->error);
        $this->assertSame('review', $project->status);

        $this->postJson(route('projects.sources.retry', [$project->token, $unsupported->id]))
            ->assertOk()
            ->assertJsonPath('counts.pending', 1);

        Queue::assertPushed(ReadSourceJob::class);
    }
}
