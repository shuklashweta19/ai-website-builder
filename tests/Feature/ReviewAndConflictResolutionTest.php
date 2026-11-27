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
        $this->assertNotNull($fact->source_updated_at);
        $this->assertDatabaseHas('fact_audit', [
            'fact_id' => $fact->id,
            'action' => 'extracted',
        ]);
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

        // Review page & image preview render
        $this->get(route('projects.review', $project->token))
            ->assertOk()
            ->assertSee('Low confidence (45%)')
            ->assertSee('Live Fact Debate');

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
}
