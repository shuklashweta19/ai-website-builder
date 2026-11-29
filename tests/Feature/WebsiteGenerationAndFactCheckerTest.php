<?php

namespace Tests\Feature;

use App\Jobs\GenerateSiteJob;
use App\Models\Fact;
use App\Models\MenuItem;
use App\Models\Project;
use App\Models\Source;
use App\Services\ConflictDetector;
use App\Services\FactChecker;
use App\Services\GeminiClient;
use App\Services\SiteGenerator;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class WebsiteGenerationAndFactCheckerTest extends TestCase
{
    use DatabaseTransactions;

    public function test_site_generator_uses_only_confirmed_facts_omits_missing_sections_and_flags_unsupported_claims(): void
    {
        $project = Project::create([
            'business_name' => 'Serene Lotus Spa',
            'city' => 'Pune',
            'status' => 'ready_to_generate',
        ]);

        $pdf = Source::create(['project_id' => $project->id, 'type' => 'pdf', 'label' => 'brochure.pdf', 'status' => 'ok']);

        $phoneFact = Fact::create([
            'project_id' => $project->id,
            'source_id' => $pdf->id,
            'field' => 'phone',
            'value' => '+91 98765 43210',
            'normalized_value' => '+919876543210',
            'status' => 'confirmed',
        ]);

        $aboutFact = Fact::create([
            'project_id' => $project->id,
            'source_id' => $pdf->id,
            'field' => 'about',
            'value' => 'Calm Ayurvedic spa in Koregaon Park opened in 2019.',
            'normalized_value' => 'calm ayurvedic spa in koregaon park opened in 2019',
            'status' => 'confirmed',
        ]);

        // Rejected & unverified facts must NEVER be sent or verified
        $rejectedFact = Fact::create([
            'project_id' => $project->id,
            'source_id' => $pdf->id,
            'field' => 'email',
            'value' => 'fake@rejected.com',
            'normalized_value' => 'fake@rejected.com',
            'status' => 'rejected',
        ]);

        $confirmedMenu = MenuItem::create([
            'project_id' => $project->id,
            'source_id' => $pdf->id,
            'name' => 'Swedish Massage',
            'price' => '₹1,500',
            'confidence' => 0.95,
            'confirmed' => true,
        ]);

        $unconfirmedMenu = MenuItem::create([
            'project_id' => $project->id,
            'source_id' => $pdf->id,
            'name' => 'Unconfirmed Gold Facial',
            'price' => '₹9,999',
            'confidence' => 0.40,
            'confirmed' => false,
        ]);

        // No gallery images, no hours/address, no testimonials => those sections must NOT be generated!
        Http::fake([
            'https://generativelanguage.googleapis.com/*' => Http::response([
                'candidates' => [[
                    'content' => ['parts' => [[
                        'text' => json_encode([
                            'sections' => [
                                [
                                    'type' => 'navbar',
                                    'sentences' => [],
                                ],
                                [
                                    'type' => 'hero',
                                    'headline' => 'Serene Lotus Spa',
                                    'tagline' => 'Peaceful care in Pune',
                                    'sentences' => [
                                        ['text' => 'Call +91 98765 43210 to book your visit.', 'fact_ids' => [$phoneFact->id]],
                                        ['text' => 'Take a quiet breath and unwind.', 'fact_ids' => []],
                                    ],
                                ],
                                [
                                    'type' => 'about',
                                    'heading' => 'About Us',
                                    'sentences' => [
                                        ['text' => 'Opened in 2019 in Koregaon Park.', 'fact_ids' => [$aboutFact->id]],
                                        // Hallucinated claim: 25 years not in aboutFact!
                                        ['text' => 'Trusted by 5000 guests for 25 years.', 'fact_ids' => [$aboutFact->id]],
                                    ],
                                ],
                                [
                                    'type' => 'pricing',
                                    'heading' => 'Menu & Pricing',
                                    'sentences' => [
                                        ['text' => 'Swedish Massage is ₹1,500.', 'fact_ids' => [], 'menu_item_ids' => [$confirmedMenu->id]],
                                    ],
                                ],
                                [
                                    'type' => 'contact',
                                    'heading' => 'Contact',
                                    'sentences' => [
                                        // Citing a rejected fact ID must be flagged unsupported!
                                        ['text' => 'Email fake@rejected.com.', 'fact_ids' => [$rejectedFact->id]],
                                    ],
                                ],
                                // Even if AI tried to output testimonials or gallery, SiteGenerator omits disallowed sections.
                                [
                                    'type' => 'testimonials',
                                    'heading' => 'Testimonials',
                                    'sentences' => [['text' => 'Best spa ever!', 'fact_ids' => []]],
                                ],
                            ],
                        ]),
                    ]]],
                ]],
            ], 200),
        ]);

        $generator = new SiteGenerator(
            new GeminiClient('test-key', 'gemini-2.5-flash'),
            new ConflictDetector(),
            new FactChecker()
        );

        $site = $generator->generate($project);

        // Prompt must NOT include rejected fact or unconfirmed menu item
        Http::assertSent(function ($request): bool {
            $promptText = $request['contents'][0]['parts'][0]['text'] ?? '';

            return str_contains($promptText, 'Swedish Massage')
                && ! str_contains($promptText, 'Unconfirmed Gold Facial')
                && ! str_contains($promptText, 'fake@rejected.com');
        });

        $types = $site->sections->pluck('type')->all();
        $this->assertContains('navbar', $types);
        $this->assertContains('hero', $types);
        $this->assertContains('about', $types);
        $this->assertContains('services', $types);
        $this->assertContains('pricing', $types);
        $this->assertContains('contact', $types);
        $this->assertContains('footer', $types);
        $this->assertNotContains('gallery', $types);
        $this->assertNotContains('hours_location', $types);
        $this->assertNotContains('testimonials', $types);

        // Pricing strictly contains only confirmedMenu, never unconfirmedMenu
        $pricingSection = $site->sections->firstWhere('type', 'pricing');
        $this->assertCount(1, $pricingSection->content_json['items']);
        $this->assertSame('Swedish Massage', $pricingSection->content_json['items'][0]['name']);

        // FactChecker verified 3 sentences (+91 98765 43210, 2019, ₹1,500), 1 wording, 2 unsupported (5000/25 + rejectedFact)
        $summary = (new FactChecker())->summarizeSite($site);
        $this->assertSame(3, $summary['verified_count']);
        $this->assertSame(1, $summary['wording_count']);
        $this->assertSame(2, $summary['unsupported_count']);
        $this->assertSame(60.0, $summary['trust_score']);

        $aboutSection = $site->sections->firstWhere('type', 'about');
        $this->assertSame('verified', $aboutSection->content_json['sentences'][0]['status']);
        $this->assertSame('unsupported', $aboutSection->content_json['sentences'][1]['status']);
        $this->assertContains('25', $aboutSection->content_json['sentences'][1]['unmatched_tokens']);
    }

    public function test_site_generator_retries_once_on_invalid_json_and_recovers(): void
    {
        $project = Project::create(['business_name' => 'Retry Cafe', 'status' => 'ready_to_generate']);
        Fact::create(['project_id' => $project->id, 'field' => 'phone', 'value' => '+91 98220 12345', 'normalized_value' => '+919822012345', 'status' => 'confirmed']);

        Http::fakeSequence('https://generativelanguage.googleapis.com/*')
            ->push(['candidates' => [['content' => ['parts' => [['text' => 'invalid { json']]]]]], 200)
            ->push(['candidates' => [['content' => ['parts' => [['text' => json_encode([
                'sections' => [
                    ['type' => 'navbar', 'sentences' => []],
                    ['type' => 'hero', 'headline' => 'Retry Cafe', 'sentences' => []],
                    ['type' => 'contact', 'sentences' => []],
                    ['type' => 'footer', 'sentences' => []],
                ],
            ])]]]]]], 200);

        $generator = new SiteGenerator(
            new GeminiClient('test-key', 'gemini-2.5-flash'),
            new ConflictDetector(),
            new FactChecker()
        );

        $site = $generator->generate($project);
        $this->assertSame('retry-cafe', $site->slug);
        Http::assertSentCount(2);
    }

    public function test_generate_site_job_handles_double_failure_gracefully_without_losing_facts(): void
    {
        $project = Project::create(['business_name' => 'Safe Cafe', 'status' => 'generating']);
        $fact = Fact::create(['project_id' => $project->id, 'field' => 'phone', 'value' => '+91 98220 12345', 'normalized_value' => '+919822012345', 'status' => 'confirmed']);

        Http::fake([
            'https://generativelanguage.googleapis.com/*' => Http::response([
                'candidates' => [['content' => ['parts' => [['text' => 'not json at all']]]]],
            ], 200),
        ]);

        config()->set('services.gemini.api_key', 'test-key');

        $job = new GenerateSiteJob($project->id);
        $job->handle(app(SiteGenerator::class));

        $project->refresh();
        $this->assertSame('generation_failed', $project->status);
        $this->assertNotEmpty($project->chosen_candidate_json['generation_error'] ?? null);
        $this->assertSame('confirmed', $fact->fresh()->status);

        $this->get(route('projects.generating', $project->token))->assertOk();
        $this->getJson(route('projects.generating.status', $project->token))
            ->assertOk()
            ->assertJsonPath('done', true)
            ->assertJsonPath('project.status', 'generation_failed');
    }

    public function test_generation_endpoint_enforces_readiness_and_dispatches_job(): void
    {
        Queue::fake();

        $project = Project::create(['business_name' => 'Gate Spa', 'status' => 'review']);
        Fact::create(['project_id' => $project->id, 'field' => 'phone', 'value' => '9811111111', 'normalized_value' => '+919811111111', 'status' => 'unverified']);
        Fact::create(['project_id' => $project->id, 'field' => 'phone', 'value' => '9822222222', 'normalized_value' => '+919822222222', 'status' => 'unverified']);

        // Blocked by conflict
        $this->post(route('projects.generate', $project->token))
            ->assertRedirect(route('projects.review', $project->token))
            ->assertSessionHasErrors('readiness');
        Queue::assertNothingPushed();

        // Resolve conflict
        $this->post(route('projects.review.conflicts', $project->token), [
            'field' => 'phone',
            'resolution' => 'choose',
            'normalized_value' => '+919811111111',
        ])->assertRedirect();

        // Now allowed -> dispatches GenerateSiteJob & redirects to Generating screen
        $this->post(route('projects.generate', $project->token))
            ->assertRedirect(route('projects.generating', $project->token));

        Queue::assertPushed(GenerateSiteJob::class, 1);
        $this->get(route('projects.generating', $project->token))
            ->assertOk()
            ->assertSee('Writing only from what you confirmed.')
            ->assertSee('Your site is ready for a look')
            ->assertSee('Backed by your facts')
            ->assertSee('Friendly wording')
            ->assertSee('Needs your check');
    }
}
