<?php

namespace Tests\Feature;

use App\Jobs\GenerateSiteJob;
use App\Jobs\ReadSourceJob;
use App\Models\Fact;
use App\Models\Project;
use App\Models\Source;
use App\Services\FactChecker;
use App\Services\FactExtractor;
use App\Services\GeminiClient;
use App\Services\SiteGenerator;
use App\Services\SourceReader\PdfImageReader;
use App\Services\SourceReader\SearchReader;
use App\Services\SourceReader\SocialReader;
use App\Services\SourceReader\WebsiteReader;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class EndToEndIntegrationTest extends TestCase
{
    use DatabaseTransactions;

    public function test_database_queue_driver_is_configured_without_redis(): void
    {
        $envExample = file_get_contents(base_path('.env.example')) ?: '';
        $this->assertStringContainsString('QUEUE_CONNECTION=database', $envExample);
        $this->assertSame('jobs', config('queue.connections.database.table'));

        config()->set('queue.default', 'database');
        $before = DB::table('jobs')->count();
        ReadSourceJob::dispatch(999999);
        $this->assertSame($before + 1, DB::table('jobs')->count());
    }

    public function test_gemini_rate_limit_429_and_response_caching_prevent_duplicate_calls(): void
    {
        $project = Project::create(['business_name' => 'Cache Spa', 'status' => 'reading']);
        $source = Source::create([
            'project_id' => $project->id,
            'type' => 'search',
            'label' => 'Web search',
            'status' => 'pending',
        ]);

        // First test 429 rate-limit message with separated WebSearchClient + Gemini extraction
        config()->set('services.search.provider', 'serper');
        config()->set('services.search.api_key', 'test-search-key');

        Http::fake([
            'https://google.serper.dev/*' => Http::response([
                'organic' => [
                    ['title' => 'Cache Spa Pune', 'snippet' => 'Koregaon Park Pune', 'link' => 'https://cachespa.in'],
                ],
            ], 200),
            'https://generativelanguage.googleapis.com/*' => Http::response([
                'error' => ['message' => 'Quota exceeded per minute'],
            ], 429),
        ]);

        $gemini = new GeminiClient('test-key', 'gemini-2.5-flash');
        $extractor = new FactExtractor($gemini);
        $searchReader = new SearchReader($gemini, $extractor);

        try {
            $searchReader->read($source);
            $this->fail('Expected rate-limit RuntimeException was not thrown.');
        } catch (\RuntimeException $e) {
            $this->assertStringContainsString('429', $e->getMessage());
        }

        // Now test caching: pre-populated ai_response_json must NOT trigger any HTTP call
        Http::fake([
            'https://generativelanguage.googleapis.com/*' => Http::response([], 500),
        ]);

        $cachedSource = Source::create([
            'project_id' => $project->id,
            'type' => 'search',
            'label' => 'Cached search',
            'status' => 'pending',
            'ai_response_json' => [
                'candidates' => [
                    ['name' => 'Cache Spa Pune', 'address' => 'KP, Pune', 'phone' => '+919876543210', 'url' => null],
                ],
                'facts' => [
                    ['field' => 'phone', 'value' => '+919876543210', 'evidence' => 'Listed +919876543210', 'confidence' => 0.95],
                ],
                'menu_items' => [],
            ],
        ]);

        $searchReader->read($cachedSource);
        $cachedSource->refresh();
        $this->assertSame('ok', $cachedSource->status);
        $this->assertSame(1, $cachedSource->candidates()->count());
        $this->assertSame(1, $cachedSource->facts()->count());
    }

    public function test_complete_end_to_end_flow_from_intake_to_publish_and_launch_kit(): void
    {
        Storage::fake('local');
        Queue::fake();
        config()->set('services.gemini.api_key', 'test-key');

        // 1. Intake with menu image, unreadable empty PDF, blocked Instagram, and pasted notes
        $menuPhoto = UploadedFile::fake()->image('menu.png', 500, 500);
        $emptyPdf = UploadedFile::fake()->create('corrupt.pdf', 0, 'application/pdf');

        $this->post('/projects', [
            'business_name' => 'Tulsi Wellness Studio',
            'city' => 'Pune',
            'instagram_url' => 'https://instagram.com/tulsiwellness',
            'pasted_text' => 'Call front desk +91 98220 44444. Open Tue-Sun 10am-8pm.',
            'run_web_search' => '1',
            'files' => [$menuPhoto, $emptyPdf],
        ])->assertRedirect();

        $project = Project::query()->where('business_name', 'Tulsi Wellness Studio')->firstOrFail();
        Queue::assertPushed(ReadSourceJob::class, 5);

        // 2. Process sources directly (simulating queue worker)
        $gemini = app(GeminiClient::class);
        $extractor = app(FactExtractor::class);

        $imageSource = $project->sources()->where('type', 'image')->firstOrFail();
        $pdfSource = $project->sources()->where('type', 'pdf')->firstOrFail();
        $socialSource = $project->sources()->where('type', 'social')->firstOrFail();
        $searchSource = $project->sources()->where('type', 'search')->firstOrFail();
        $pastedSource = $project->sources()->where('type', 'pasted')->firstOrFail();

        // Unreadable empty PDF fails gracefully
        (new PdfImageReader($gemini, $extractor))->read($pdfSource);
        $this->assertSame('failed', $pdfSource->fresh()->status);

        // Social blocked fallback -> paste bio
        $socialSource->update(['status' => 'blocked', 'error' => 'Instagram blocks automated reading.']);
        $this->postJson(route('projects.sources.paste', [$project->token, $socialSource->id]), [
            'raw_text' => 'Booking phone +91 98220 55555. Koregaon Park Lane 5, Pune.',
        ])->assertOk();

        // Mock Serper search + Gemini responses for menu photo, search candidates, pasted notes, and pasted social
        config()->set('services.search.provider', 'serper');
        config()->set('services.search.api_key', 'test-search-key');

        Http::fake([
            'https://google.serper.dev/*' => Http::response([
                'organic' => [
                    [
                        'title' => 'Tulsi Wellness Studio',
                        'snippet' => 'Lane 5 Koregaon Park, Pune. Call +919822044444.',
                        'link' => 'https://tulsiwellness.example.com',
                    ],
                    [
                        'title' => 'Tulsi Wellness Mumbai',
                        'snippet' => 'Bandra, Mumbai. Call +919822000000.',
                        'link' => 'https://tulsimumbai.example.com',
                    ],
                ],
            ], 200),
            'https://generativelanguage.googleapis.com/*' => Http::sequence()
                // Menu image extraction
                ->push(['candidates' => [['content' => ['parts' => [['text' => json_encode([
                    'unreadable' => false,
                    'raw_text' => 'Tulsi Wellness Koregaon Park. Abhyanga Massage Rs 1800.',
                    'facts' => [
                        ['field' => 'about', 'value' => 'Ayurvedic wellness studio in Koregaon Park, Pune.', 'evidence' => 'Tulsi Wellness Koregaon Park', 'confidence' => 0.95],
                    ],
                    'menu_items' => [
                        ['name' => 'Abhyanga Massage', 'price' => '₹1,800', 'description' => '60 min', 'confidence' => 0.94],
                        ['name' => 'Blurry Item', 'price' => '₹999', 'description' => null, 'confidence' => 0.42],
                    ],
                ])]]]]]], 200)
                // Search results structured JSON (Gemini::json only, no groundedSearch)
                ->push(['candidates' => [['content' => ['parts' => [['text' => json_encode([
                    'candidates' => [
                        ['name' => 'Tulsi Wellness Studio', 'address' => 'Lane 5 Koregaon Park, Pune', 'phone' => '+919822044444', 'url' => 'https://tulsiwellness.example.com'],
                        ['name' => 'Tulsi Wellness Mumbai', 'address' => 'Bandra, Mumbai', 'phone' => '+919822000000', 'url' => 'https://tulsimumbai.example.com'],
                    ],
                    'facts' => [],
                    'menu_items' => [],
                ])]]]]]], 200)
                // Pasted notes extraction
                ->push(['candidates' => [['content' => ['parts' => [['text' => json_encode([
                    'facts' => [
                        ['field' => 'phone', 'value' => '+91 98220 44444', 'evidence' => 'Call front desk +91 98220 44444', 'confidence' => 0.98],
                        ['field' => 'hours', 'value' => 'Tue-Sun 10am-8pm', 'evidence' => 'Open Tue-Sun 10am-8pm', 'confidence' => 0.96],
                    ],
                    'menu_items' => [],
                ])]]]]]], 200)
                // Pasted social extraction (different phone -> triggers conflict!)
                ->push(['candidates' => [['content' => ['parts' => [['text' => json_encode([
                    'facts' => [
                        ['field' => 'phone', 'value' => '+91 98220 55555', 'evidence' => 'Booking phone +91 98220 55555', 'confidence' => 0.92],
                        ['field' => 'address', 'value' => 'Lane 5 Koregaon Park, Pune', 'evidence' => 'Koregaon Park Lane 5, Pune', 'confidence' => 0.95],
                    ],
                    'menu_items' => [],
                ])]]]]]], 200),
        ]);

        $readJob = function (Source $src) use ($gemini, $extractor): void {
            (new ReadSourceJob($src->id))->handle(
                new PdfImageReader($gemini, $extractor),
                new WebsiteReader($gemini, $extractor),
                new SocialReader($gemini, $extractor),
                new SearchReader($gemini, $extractor),
                $extractor,
                $gemini
            );
        };

        $readJob($imageSource);
        $readJob($searchSource);
        $readJob($pastedSource);
        $readJob($socialSource);

        $this->assertSame('review', $project->fresh()->status);

        // 3. Review: select candidate, confirm only high-confidence menu item, resolve phone conflict
        $candidate = $project->candidates()->where('name', 'Tulsi Wellness Studio')->firstOrFail();
        $this->post(route('projects.review.candidates', $project->token), ['candidate_id' => $candidate->id])->assertRedirect();

        $goodMenu = $project->menuItems()->where('name', 'Abhyanga Massage')->firstOrFail();
        $blurryMenu = $project->menuItems()->where('name', 'Blurry Item')->firstOrFail();
        $this->post(route('projects.review.menu-items', $project->token), [
            'items' => [
                $goodMenu->id => ['name' => 'Abhyanga Massage', 'price' => '₹1,800', 'description' => '60 min', 'confirmed' => '1'],
                $blurryMenu->id => ['name' => 'Blurry Item', 'price' => '₹999'],
            ],
        ])->assertRedirect();

        // Still blocked by phone conflict
        $this->post(route('projects.generate', $project->token))
            ->assertRedirect(route('projects.review', $project->token))
            ->assertSessionHasErrors('readiness');

        $this->post(route('projects.review.conflicts', $project->token), [
            'field' => 'phone',
            'resolution' => 'choose',
            'normalized_value' => '+919822044444',
        ])->assertRedirect();

        // 4. Generate website
        $this->post(route('projects.generate', $project->token))
            ->assertRedirect(route('projects.generating', $project->token));

        $aboutFact = $project->facts()->usable()->where('field', 'about')->firstOrFail();
        $phoneFact = $project->facts()->usable()->where('field', 'phone')->firstOrFail();

        Http::swap(new \Illuminate\Http\Client\Factory());
        Http::fake([
            'https://generativelanguage.googleapis.com/*' => Http::response([
                'candidates' => [[
                    'content' => ['parts' => [[
                        'text' => json_encode([
                            'sections' => [
                                ['type' => 'navbar', 'sentences' => []],
                                ['type' => 'hero', 'headline' => 'Tulsi Wellness Studio', 'tagline' => 'Ayurvedic care in Pune', 'sentences' => [
                                    ['text' => 'Call +91 98220 44444 to book.', 'fact_ids' => [$phoneFact->id]],
                                ]],
                                ['type' => 'about', 'heading' => 'About Us', 'sentences' => [
                                    ['text' => 'Ayurvedic wellness studio in Koregaon Park, Pune.', 'fact_ids' => [$aboutFact->id]],
                                ]],
                                ['type' => 'pricing', 'heading' => 'Menu & Pricing', 'sentences' => [
                                    ['text' => 'Abhyanga Massage is ₹1,800.', 'fact_ids' => [], 'menu_item_ids' => [$goodMenu->id]],
                                ]],
                                ['type' => 'hours_location', 'sentences' => []],
                                ['type' => 'contact', 'sentences' => []],
                                ['type' => 'footer', 'sentences' => []],
                            ],
                        ]),
                    ]]],
                ]],
            ], 200),
        ]);

        (new GenerateSiteJob($project->id))->handle(app(SiteGenerator::class));
        $project->refresh();
        $this->assertSame('generated', $project->status);

        $site = $project->site()->with('sections')->firstOrFail();
        $this->assertSame(100.0, (float) $site->trust_score);

        // 5. Editor: edit about section with fake price -> drops Trust Score -> confirm claim -> restores 100%
        $aboutSection = $site->sections->firstWhere('type', 'about');
        $this->patchJson(route('projects.editor.sections.update', [$project->token, $aboutSection->id]), [
            'content' => [
                'heading' => 'About Us',
                'sentences' => [
                    ['text' => 'Special session for ₹2,200.', 'fact_ids' => [$aboutFact->id]],
                ],
            ],
        ])->assertOk()->assertJsonPath('summary.unsupported_count', 1);

        $this->postJson(route('projects.editor.sentences.confirm', [$project->token, $aboutSection->id, 0]))
            ->assertOk()
            ->assertJsonPath('summary.trust_score', 100);

        // 6. Publish + Launch Kit + Poster
        $this->post(route('projects.publish', $project->token))
            ->assertRedirect(route('projects.published', $project->token));

        $site->refresh();
        $this->get(route('sites.show', $site->slug))
            ->assertOk()
            ->assertSee('Tulsi Wellness Studio')
            ->assertSee('Abhyanga Massage')
            ->assertDontSee('Blurry Item')
            ->assertDontSee($project->token);

        $this->get(route('projects.published', $project->token))
            ->assertOk()
            ->assertSee('<svg', false)
            ->assertSee('+91 98220 44444');

        $this->get(route('projects.poster', $project->token))
            ->assertOk()
            ->assertSee('Print / Save as PDF');
    }
}
