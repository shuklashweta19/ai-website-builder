<?php

namespace Tests\Feature;

use App\Models\Candidate;
use App\Models\Fact;
use App\Models\FactAudit;
use App\Models\MenuItem;
use App\Models\Project;
use App\Models\Source;
use App\Services\ConflictDetector;
use App\Services\FactExtractor;
use App\Services\GeminiClient;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ReviewAndConflictResolutionTest extends TestCase
{
    use DatabaseTransactions;

    public function test_fact_extractor_stores_evidence_metadata_and_audit(): void
    {
        $project = Project::create(['business_name' => 'Serene Spa', 'city' => 'Pune', 'status' => 'review']);
        $source = Source::create([
            'project_id' => $project->id,
            'type' => 'website',
            'label' => 'serenespa.in',
            'url' => 'https://serenespa.in',
            'status' => 'ok',
            'raw_text' => 'Visit Serene Spa at 12 MG Road, Pune. Call 09876543210.',
        ]);

        Http::fake([
            'https://generativelanguage.googleapis.com/*' => Http::response([
                'candidates' => [[
                    'content' => ['parts' => [[
                        'text' => json_encode([
                            'facts' => [
                                [
                                    'field' => 'phone',
                                    'value' => '09876543210',
                                    'evidence' => 'Call 09876543210.',
                                    'confidence' => 0.94,
                                ],
                            ],
                            'menu_items' => [],
                        ]),
                    ]]],
                ]],
            ], 200),
        ]);

        $extractor = new FactExtractor(new GeminiClient('test-key', 'gemini-2.5-flash'));
        $extractor->extractFromText((string) $source->raw_text, $source);

        $fact = Fact::query()->where('source_id', $source->id)->firstOrFail();
        $this->assertSame('+919876543210', $fact->normalized_value);
        $this->assertSame('Call 09876543210.', $fact->evidence);
        $this->assertSame('website', $fact->metadata_json['source_type'] ?? null);
        $this->assertNull($fact->source_updated_at);
        $this->assertDatabaseHas('fact_audit', [
            'fact_id' => $fact->id,
            'action' => 'extracted',
        ]);

        // When a real source date (e.g. Last-Modified header) is supplied, source_updated_at is recorded.
        $realDate = now()->subDays(3)->startOfSecond();
        $datedSource = Source::create([
            'project_id' => $project->id,
            'type' => 'website',
            'label' => 'dated.in',
            'url' => 'https://dated.in',
            'status' => 'ok',
            'raw_text' => 'Call +91 98220 33333.',
        ]);
        Http::swap(new \Illuminate\Http\Client\Factory());
        Http::fake([
            'https://generativelanguage.googleapis.com/*' => Http::response([
                'candidates' => [[
                    'content' => ['parts' => [[
                        'text' => json_encode([
                            'facts' => [
                                ['field' => 'hours', 'value' => '9am-6pm', 'evidence' => 'Call +91 98220 33333.', 'confidence' => 0.90],
                            ],
                            'menu_items' => [],
                        ]),
                    ]]],
                ]],
            ], 200),
        ]);
        (new FactExtractor(new GeminiClient('test-key', 'gemini-flash-lite-latest')))->extractFromText((string) $datedSource->raw_text, $datedSource, null, $realDate);
        $datedFact = Fact::query()->where('source_id', $datedSource->id)->firstOrFail();
        $this->assertSame($realDate->toIso8601String(), $datedFact->source_updated_at?->toIso8601String());
    }

    public function test_conflict_detector_normalizes_equivalent_phones_and_scores_live_fact_debate_advisory_only(): void
    {
        $project = Project::create(['business_name' => 'Lotus Cafe', 'status' => 'review']);

        $website = Source::create(['project_id' => $project->id, 'type' => 'website', 'label' => 'lotuscafe.in', 'status' => 'ok', 'updated_at' => now()]);
        $pdf = Source::create(['project_id' => $project->id, 'type' => 'pdf', 'label' => 'menu.pdf', 'status' => 'ok', 'updated_at' => now()->subDay()]);
        $social = Source::create(['project_id' => $project->id, 'type' => 'social', 'label' => 'Instagram', 'status' => 'ok', 'updated_at' => now()->subDays(45)]);

        // Equivalent phone formats should NOT conflict.
        Fact::create([
            'project_id' => $project->id,
            'source_id' => $website->id,
            'field' => 'whatsapp',
            'value' => '+91 98765 43210',
            'normalized_value' => ConflictDetector::normalize('whatsapp', '+91 98765 43210'),
            'status' => 'unverified',
        ]);
        Fact::create([
            'project_id' => $project->id,
            'source_id' => $pdf->id,
            'field' => 'whatsapp',
            'value' => '09876543210',
            'normalized_value' => ConflictDetector::normalize('whatsapp', '09876543210'),
            'status' => 'unverified',
        ]);

        // Conflicting phone numbers across 2 corroborated sources vs 1 older social source.
        $f1 = Fact::create([
            'project_id' => $project->id,
            'source_id' => $website->id,
            'field' => 'phone',
            'value' => '+91 98220 11111',
            'normalized_value' => '+919822011111',
            'evidence' => 'Front desk: +91 98220 11111',
            'confidence' => 0.96,
            'source_updated_at' => now(),
            'status' => 'unverified',
        ]);
        $f2 = Fact::create([
            'project_id' => $project->id,
            'source_id' => $pdf->id,
            'field' => 'phone',
            'value' => '09822011111',
            'normalized_value' => '+919822011111',
            'evidence' => 'Call 09822011111 for bookings',
            'confidence' => 0.92,
            'source_updated_at' => now()->subDay(),
            'status' => 'unverified',
        ]);
        $f3 = Fact::create([
            'project_id' => $project->id,
            'source_id' => $social->id,
            'field' => 'phone',
            'value' => '+91 98220 99999',
            'normalized_value' => '+919822099999',
            'evidence' => 'DM or call 98220 99999',
            'confidence' => 0.70,
            'source_updated_at' => now()->subDays(45),
            'status' => 'unverified',
        ]);

        $detector = new ConflictDetector();
        $conflicts = $detector->detectConflicts($project);

        $this->assertCount(1, $conflicts);
        $this->assertSame('phone', $conflicts[0]['field']);
        $this->assertCount(2, $conflicts[0]['candidates']);

        $top = $conflicts[0]['candidates'][0];
        $second = $conflicts[0]['candidates'][1];

        $this->assertSame('+919822011111', $top['normalized_value']);
        $this->assertTrue($top['is_suggested']);
        $this->assertFalse($second['is_suggested']);
        $this->assertGreaterThan($second['evidence_score'], $top['evidence_score']);

        // Advisory only: none of the facts were auto-confirmed or auto-rejected.
        $this->assertSame('unverified', $f1->fresh()->status);
        $this->assertSame('unverified', $f2->fresh()->status);
        $this->assertSame('unverified', $f3->fresh()->status);
    }

    public function test_conflict_resolutions_choose_both_and_custom_preserve_audit_history(): void
    {
        $project = Project::create(['business_name' => 'Aroma Bakery', 'status' => 'review']);
        $s1 = Source::create(['project_id' => $project->id, 'type' => 'website', 'label' => 'site', 'status' => 'ok']);
        $s2 = Source::create(['project_id' => $project->id, 'type' => 'pdf', 'label' => 'flyer.pdf', 'status' => 'ok']);

        // 1. Choose one email
        $e1 = Fact::create(['project_id' => $project->id, 'source_id' => $s1->id, 'field' => 'email', 'value' => 'hello@aroma.in', 'normalized_value' => 'hello@aroma.in', 'status' => 'unverified']);
        $e2 = Fact::create(['project_id' => $project->id, 'source_id' => $s2->id, 'field' => 'email', 'value' => 'old@aroma.in', 'normalized_value' => 'old@aroma.in', 'status' => 'unverified']);

        $this->post(route('projects.review.conflicts', $project->token), [
            'field' => 'email',
            'resolution' => 'choose',
            'normalized_value' => 'hello@aroma.in',
        ])->assertRedirect();

        $this->assertSame('confirmed', $e1->fresh()->status);
        $this->assertSame('rejected', $e2->fresh()->status);
        $this->assertDatabaseHas('fact_audit', ['fact_id' => $e2->id, 'action' => 'rejected', 'old_value' => 'old@aroma.in']);

        // 2. Keep both phones (primary + secondary)
        $p1 = Fact::create(['project_id' => $project->id, 'source_id' => $s1->id, 'field' => 'phone', 'value' => '+91 98111 11111', 'normalized_value' => '+919811111111', 'status' => 'unverified']);
        $p2 = Fact::create(['project_id' => $project->id, 'source_id' => $s2->id, 'field' => 'phone', 'value' => '+91 98222 22222', 'normalized_value' => '+919822222222', 'status' => 'unverified']);

        $this->post(route('projects.review.conflicts', $project->token), [
            'field' => 'phone',
            'resolution' => 'both',
            'primary_normalized' => '+919822222222',
        ])->assertRedirect();

        $this->assertSame('confirmed', $p1->fresh()->status);
        $this->assertSame('secondary', $p1->fresh()->metadata_json['role'] ?? null);
        $this->assertSame('confirmed', $p2->fresh()->status);
        $this->assertSame('primary', $p2->fresh()->metadata_json['role'] ?? null);

        // 3. Custom value for address rejects both prior addresses and keeps audit
        $a1 = Fact::create(['project_id' => $project->id, 'source_id' => $s1->id, 'field' => 'address', 'value' => '10 Old St, Pune', 'normalized_value' => '10 old st pune', 'status' => 'unverified']);
        $a2 = Fact::create(['project_id' => $project->id, 'source_id' => $s2->id, 'field' => 'address', 'value' => '20 Other Rd, Pune', 'normalized_value' => '20 other rd pune', 'status' => 'unverified']);

        $this->post(route('projects.review.conflicts', $project->token), [
            'field' => 'address',
            'resolution' => 'custom',
            'custom_value' => '45 New Lane, Koregaon Park, Pune',
        ])->assertRedirect();

        $this->assertSame('rejected', $a1->fresh()->status);
        $this->assertSame('rejected', $a2->fresh()->status);
        $this->assertDatabaseHas('facts', ['project_id' => $project->id, 'field' => 'address', 'value' => '45 New Lane, Koregaon Park, Pune', 'status' => 'user_provided']);
        $this->assertSame([], (new ConflictDetector())->detectConflicts($project->fresh()));
    }

    public function test_menu_confirmation_and_readiness_gates_block_until_resolved(): void
    {
        Storage::fake('local');

        $project = Project::create(['business_name' => 'Zen Yoga', 'city' => 'Pune', 'status' => 'review']);
        $imgPath = "projects/{$project->id}/menu.png";
        Storage::disk('local')->put($imgPath, base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+a8b0AAAAASUVORK5CYII='));

        $imgSource = Source::create([
            'project_id' => $project->id,
            'type' => 'image',
            'label' => 'menu.png',
            'path' => $imgPath,
            'status' => 'ok',
        ]);

        $c1 = Candidate::create(['project_id' => $project->id, 'name' => 'Zen Yoga Pune', 'address' => 'KP, Pune', 'selected' => false]);
        $c2 = Candidate::create(['project_id' => $project->id, 'name' => 'Zen Yoga Mumbai', 'address' => 'Bandra, Mumbai', 'selected' => false]);

        $m1 = MenuItem::create(['project_id' => $project->id, 'source_id' => $imgSource->id, 'name' => 'Drop-in Class', 'price' => '₹500', 'confidence' => 0.95, 'confirmed' => false]);
        $m2 = MenuItem::create(['project_id' => $project->id, 'source_id' => $imgSource->id, 'name' => 'Blurry Item', 'price' => '₹999', 'confidence' => 0.45, 'confirmed' => false]);

        Fact::create(['project_id' => $project->id, 'source_id' => $imgSource->id, 'field' => 'hours', 'value' => '6am-8pm', 'normalized_value' => '6am-8pm', 'status' => 'unverified']);
        Fact::create(['project_id' => $project->id, 'source_id' => $imgSource->id, 'field' => 'hours', 'value' => '7am-9pm', 'normalized_value' => '7am-9pm', 'status' => 'unverified']);

        // Review page & image preview render with warm copy and no jargon
        $this->get(route('projects.review', $project->token))
            ->assertOk()
            ->assertSee('Does this look right?')
            ->assertSee("A few things don't match", false)
            ->assertSee('Our best guess, you decide')
            ->assertSee('Needs a quick look (45%)')
            ->assertDontSee('Live Fact Debate');

        $this->get(route('projects.sources.preview', [$project->token, $imgSource->id]))->assertOk();

        // Confirm only m1, leaving m2 unconfirmed
        $this->post(route('projects.review.menu-items', $project->token), [
            'items' => [
                $m1->id => ['name' => 'Drop-in Class', 'price' => '₹500', 'confirmed' => '1'],
                $m2->id => ['name' => 'Blurry Item', 'price' => '₹999'],
            ],
        ])->assertRedirect();

        $this->assertTrue($m1->fresh()->confirmed);
        $this->assertFalse($m2->fresh()->confirmed);
        $this->assertSame(1, $project->menuItems()->confirmed()->count());

        // Attempt ready before candidate & conflict resolution -> blocked!
        $this->post(route('projects.review.ready', $project->token))
            ->assertSessionHasErrors('readiness');
        $this->assertSame('review', $project->fresh()->status);

        // Select candidate, still blocked by hours conflict
        $this->post(route('projects.review.candidates', $project->token), ['candidate_id' => $c1->id])->assertRedirect();
        $this->assertTrue($c1->fresh()->selected);
        $this->assertFalse($c2->fresh()->selected);

        $this->post(route('projects.review.ready', $project->token))
            ->assertSessionHasErrors('readiness');

        // Resolve hours conflict -> now allowed!
        $this->post(route('projects.review.conflicts', $project->token), [
            'field' => 'hours',
            'resolution' => 'choose',
            'normalized_value' => '6am-8pm',
        ])->assertRedirect();

        // Missing info prompt: provide phone & skip whatsapp
        $this->post(route('projects.review.facts.store', $project->token), [
            'field' => 'phone',
            'value' => '+91 98765 12345',
        ])->assertRedirect();
        $this->post(route('projects.review.missing.skip', $project->token), [
            'field' => 'whatsapp',
        ])->assertRedirect();

        $missingAfter = (new ConflictDetector())->missingFields($project->fresh());
        $this->assertArrayNotHasKey('phone', $missingAfter);
        $this->assertArrayNotHasKey('whatsapp', $missingAfter);

        // Confirm ready succeeds
        $this->post(route('projects.review.ready', $project->token))
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $this->assertSame('ready_to_generate', $project->fresh()->status);
        $this->assertFalse($m2->fresh()->confirmed);
    }

    public function test_address_specificity_containment_merge_unknown_freshness_and_plain_php_evidence_checks(): void
    {
        $project = Project::create(['business_name' => 'Sahyadri Kitchen', 'city' => 'Pune', 'status' => 'review']);
        $web = Source::create([
            'project_id' => $project->id,
            'type' => 'website',
            'label' => 'sahyadri.in',
            'status' => 'ok',
            'raw_text' => 'Located at 123 FC Road, Pune, Maharashtra. Paneer Tikka Rs 280. Dal Tadka. Free delivery.',
            'updated_at' => now(),
        ]);
        $pasted = Source::create([
            'project_id' => $project->id,
            'type' => 'pasted',
            'label' => 'Notes',
            'status' => 'ok',
            'raw_text' => 'Find us in Maharashtra. Call us soon.',
            'updated_at' => now(),
        ]);

        Http::fakeSequence('https://generativelanguage.googleapis.com/*')
            ->push(['candidates' => [['content' => ['parts' => [['text' => json_encode([
                'facts' => [
                    ['field' => 'address', 'value' => '123 FC Road, Pune, Maharashtra', 'evidence' => 'Located at 123 FC Road, Pune, Maharashtra.', 'confidence' => 0.90],
                    ['field' => 'phone', 'value' => '+91 98220 77777', 'evidence' => 'Invented quote not in text', 'confidence' => 0.99],
                ],
                'menu_items' => [
                    ['name' => 'Paneer Tikka', 'price' => '₹280', 'confidence' => 0.20], // PHP overrides to 0.95
                    ['name' => 'Dal Tadka', 'price' => null, 'confidence' => 0.99], // PHP overrides to 0.65 & unpriced
                    ['name' => 'Mystery Dessert', 'price' => '₹150', 'confidence' => 0.99], // PHP overrides to 0.30
                ],
            ])]]]]]], 200)
            ->push(['candidates' => [['content' => ['parts' => [['text' => json_encode([
                'facts' => [
                    // Bare state labeled as address -> reclassified to 'state', NOT saved as 'address'
                    ['field' => 'address', 'value' => 'Maharashtra', 'evidence' => 'Find us in Maharashtra.', 'confidence' => 0.95],
                ],
                'menu_items' => [],
            ])]]]]]], 200);

        $extractor = new FactExtractor(new GeminiClient('test-key', 'gemini-flash-lite-latest'));
        $extractor->extractFromText((string) $web->raw_text, $web);
        $extractor->extractFromText((string) $pasted->raw_text, $pasted);

        // Bare region "Maharashtra" was reclassified to 'state' rather than saved as 'address'.
        $this->assertDatabaseHas('facts', ['project_id' => $project->id, 'field' => 'state', 'value' => 'Maharashtra']);
        $this->assertSame(1, $project->facts()->where('field', 'address')->count());

        // Missing evidence quote flags fact and prevents auto-confirmation.
        $hallucinatedPhone = $project->facts()->where('field', 'phone')->firstOrFail();
        $this->assertSame('unverified', $hallucinatedPhone->status);
        $this->assertSame('evidence not found in source', $hallucinatedPhone->metadata_json['flag'] ?? null);

        // PHP-computed menu confidence ignores AI confidence.
        $paneer = $project->menuItems()->where('name', 'Paneer Tikka')->firstOrFail();
        $dal = $project->menuItems()->where('name', 'Dal Tadka')->firstOrFail();
        $mystery = $project->menuItems()->where('name', 'Mystery Dessert')->firstOrFail();
        $this->assertEqualsWithDelta(0.95, $paneer->confidence, 0.01);
        $this->assertEqualsWithDelta(0.65, $dal->confidence, 0.01);
        $this->assertEqualsWithDelta(0.30, $mystery->confidence, 0.01);
        $this->assertTrue($paneer->hasRealPrice());
        $this->assertFalse($dal->hasRealPrice());

        // Containment dedup + unknown freshness check:
        // Add a less specific address containing substring ("FC Road, Pune") without any source_updated_at.
        Fact::create([
            'project_id' => $project->id,
            'source_id' => $pasted->id,
            'field' => 'address',
            'value' => 'FC Road, Pune',
            'normalized_value' => ConflictDetector::normalize('address', 'FC Road, Pune'),
            'status' => 'unverified',
        ]);

        $detector = new ConflictDetector();
        // Because "fc road pune" is fully contained inside "123 fc road pune maharashtra", no conflict is flagged!
        $this->assertSame([], $detector->detectConflicts($project->fresh()));

        // Freshness unknown gives 0 freshness points and specificity rewards detailed address.
        $vagueOther = Fact::create([
            'project_id' => $project->id,
            'source_id' => $pasted->id,
            'field' => 'address',
            'value' => 'MG Road',
            'normalized_value' => ConflictDetector::normalize('address', 'MG Road'),
            'status' => 'unverified',
        ]);

        $conflicts = $detector->detectConflicts($project->fresh());
        $this->assertCount(1, $conflicts);
        $this->assertSame('address', $conflicts[0]['field']);
        $top = $conflicts[0]['candidates'][0];
        $second = $conflicts[0]['candidates'][1];
        $this->assertSame(0, $top['score_breakdown']['freshness']);
        $this->assertSame('Freshness: unknown', $top['freshest_human']);
        $this->assertGreaterThan($second['score_breakdown']['specificity'], $top['score_breakdown']['specificity']);

        // Review page renders "Freshness: unknown" and "evidence not found in source".
        $this->get(route('projects.review', $project->token))
            ->assertOk()
            ->assertSee('Freshness: unknown')
            ->assertSee('evidence not found in source');

        // Resolve the conflicting extra address so readiness gate can proceed cleanly.
        $vagueOther->update(['status' => 'rejected']);

        // Confirming readiness must NOT auto-confirm hallucinated phone nor allow unpriced Dal Tadka in pricing section.
        $dal->update(['confirmed' => true]);
        $this->post(route('projects.review.ready', $project->token))->assertRedirect();
        $this->assertSame('unverified', $hallucinatedPhone->fresh()->status);

        $generator = app(\App\Services\SiteGenerator::class);
        $confirmedFacts = $project->facts()->usable()->get();
        $confirmedMenuOnlyUnpriced = $project->menuItems()->confirmed()->get();
        $this->assertNotContains('pricing', $generator->determineAllowedSections($project, $confirmedFacts, $confirmedMenuOnlyUnpriced, collect()));

        // Now confirm priced Paneer Tikka alongside unpriced Dal Tadka: pricing section must include ONLY Paneer Tikka.
        $paneer->update(['confirmed' => true]);
        $confirmedMenuBoth = $project->menuItems()->confirmed()->get();
        $this->assertContains('pricing', $generator->determineAllowedSections($project, $confirmedFacts, $confirmedMenuBoth, collect()));

        Http::swap(new \Illuminate\Http\Client\Factory());
        Http::fake([
            'https://generativelanguage.googleapis.com/*' => Http::response([
                'candidates' => [[
                    'content' => ['parts' => [[
                        'text' => json_encode([
                            'sections' => [
                                ['type' => 'navbar', 'sentences' => []],
                                ['type' => 'hero', 'headline' => 'Sahyadri Kitchen', 'sentences' => []],
                                ['type' => 'pricing', 'heading' => 'Menu', 'sentences' => []],
                                ['type' => 'hours_location', 'sentences' => []],
                                ['type' => 'footer', 'sentences' => []],
                            ],
                        ]),
                    ]]],
                ]],
            ], 200),
        ]);

        $site = $generator->generate($project->fresh());
        $pricingSection = $site->sections()->where('type', 'pricing')->firstOrFail();
        $this->assertCount(1, $pricingSection->content_json['items']);
        $this->assertSame('Paneer Tikka', $pricingSection->content_json['items'][0]['name']);
    }

    public function test_all_review_actions_support_in_place_ajax_json_and_anchor_fallbacks(): void
    {
        $project = Project::create(['business_name' => 'No Jump Bistro', 'city' => 'Pune', 'status' => 'review']);
        $src = Source::create(['project_id' => $project->id, 'type' => 'website', 'label' => 'bistro.in', 'status' => 'ok']);

        $c1 = Candidate::create(['project_id' => $project->id, 'name' => 'No Jump Bistro Pune', 'selected' => false]);
        Candidate::create(['project_id' => $project->id, 'name' => 'No Jump Bistro Mumbai', 'selected' => false]);

        $facts = [];
        for ($i = 1; $i <= 10; $i++) {
            $facts[] = Fact::create([
                'project_id' => $project->id,
                'source_id' => $src->id,
                'field' => 'service',
                'value' => "Dish Special {$i}",
                'normalized_value' => "dish special {$i}",
                'status' => 'unverified',
            ]);
        }

        // Rejectable extra fact + conflicting hours
        $extra = Fact::create([
            'project_id' => $project->id,
            'source_id' => $src->id,
            'field' => 'tagline',
            'value' => 'Old tagline',
            'normalized_value' => 'old tagline',
            'status' => 'unverified',
        ]);
        Fact::create(['project_id' => $project->id, 'source_id' => $src->id, 'field' => 'hours', 'value' => '8am-10pm', 'normalized_value' => '8am-10pm', 'status' => 'unverified']);
        Fact::create(['project_id' => $project->id, 'source_id' => $src->id, 'field' => 'hours', 'value' => '9am-11pm', 'normalized_value' => '9am-11pm', 'status' => 'unverified']);

        $m1 = MenuItem::create(['project_id' => $project->id, 'source_id' => $src->id, 'name' => 'Cold Brew', 'price' => '₹180', 'confirmed' => false]);
        $m2 = MenuItem::create(['project_id' => $project->id, 'source_id' => $src->id, 'name' => 'Toast', 'price' => '₹120', 'confirmed' => false]);

        // Initial page includes anchor safety net & scroll-margin-top
        $this->get(route('projects.review', $project->token))
            ->assertOk()
            ->assertSee('scroll-mt-24')
            ->assertSee('review_scroll_y');

        // Confirm 10 facts in a row via AJAX JSON -> no redirect, status confirmed, counts advance
        foreach ($facts as $idx => $fact) {
            $this->patchJson(route('projects.review.facts.update', [$project->token, $fact->id]), [
                'value' => $fact->value,
            ])->assertOk()
                ->assertJsonPath('ok', true)
                ->assertJsonPath('fact.status', 'confirmed')
                ->assertJsonPath('summary.confirmed_facts_count', $idx + 1)
                ->assertJsonPath('summary.can_create', false);
        }

        // Reject fact via JSON
        $this->deleteJson(route('projects.review.facts.destroy', [$project->token, $extra->id]))
            ->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('fact.status', 'rejected');

        // Auto-save menu ticks individually via JSON
        $this->postJson(route('projects.review.menu-items', $project->token), [
            'items' => [$m1->id => ['name' => 'Cold Brew', 'price' => '₹180', 'confirmed' => 1]],
        ])->assertOk()->assertJsonPath('summary.confirmed_menu_count', 1);

        $this->postJson(route('projects.review.menu-items', $project->token), [
            'items' => [$m2->id => ['name' => 'Toast', 'price' => '₹120', 'confirmed' => 1]],
        ])->assertOk()->assertJsonPath('summary.confirmed_menu_count', 2);

        // Confirm category via JSON
        $this->postJson(route('projects.review.category', $project->token), [
            'category' => 'Cafe/Restaurant',
        ])->assertOk()->assertJsonPath('ok', true)->assertJsonPath('category', 'Cafe/Restaurant');

        // Choose candidate via JSON (still blocked by hours conflict)
        $this->postJson(route('projects.review.candidates', $project->token), [
            'candidate_id' => $c1->id,
        ])->assertOk()->assertJsonPath('summary.needs_candidate_selection', false)->assertJsonPath('summary.can_create', false);

        // Resolve conflict via JSON -> can_create flips to true!
        $this->postJson(route('projects.review.conflicts', $project->token), [
            'field' => 'hours',
            'resolution' => 'choose',
            'normalized_value' => '8am-10pm',
        ])->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('summary.unresolved_conflicts_count', 0)
            ->assertJsonPath('summary.can_create', true);

        // Add custom fact + skip gap via JSON
        $this->postJson(route('projects.review.facts.store', $project->token), [
            'field' => 'phone',
            'value' => '+91 98220 88888',
        ])->assertOk()->assertJsonPath('fact.field', 'phone');

        $this->postJson(route('projects.review.missing.skip', $project->token), [
            'field' => 'whatsapp',
        ])->assertOk()->assertJsonPath('ok', true);

        // Non-JS POST fallback still redirects cleanly with section anchor
        $this->post(route('projects.review.facts.store', $project->token), [
            'field' => 'about',
            'value' => 'Cozy neighborhood coffee house.',
        ])->assertRedirect(route('projects.review', $project->token).'#facts');
    }
}
