<?php

namespace Tests\Feature;

use App\Models\Fact;
use App\Models\FactAudit;
use App\Models\Project;
use App\Models\Section;
use App\Models\Site;
use App\Models\Source;
use App\Services\FactChecker;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

class TrustReceiptsTest extends TestCase
{
    use DatabaseTransactions;

    public function test_fact_checker_distinguishes_verified_wording_and_numerical_claims(): void
    {
        $project = Project::create(['business_name' => 'Lotus Wellness', 'status' => 'generated']);
        $source = Source::create(['project_id' => $project->id, 'type' => 'pdf', 'label' => 'menu.pdf', 'status' => 'ok']);

        $priceFact = Fact::create([
            'project_id' => $project->id,
            'source_id' => $source->id,
            'field' => 'service',
            'value' => '60 min Swedish Massage for ₹1,500 opened 15 Jan 2020.',
            'normalized_value' => '60 min swedish massage for ₹1,500 opened 15 jan 2020',
            'status' => 'confirmed',
        ]);

        $phoneFact = Fact::create([
            'project_id' => $project->id,
            'source_id' => $source->id,
            'field' => 'phone',
            'value' => '+91 98765 43210',
            'normalized_value' => '+919876543210',
            'status' => 'confirmed',
        ]);

        $site = Site::create([
            'project_id' => $project->id,
            'slug' => 'lotus-wellness-trust',
            'theme' => 'fresh-minimal',
        ]);

        Section::create([
            'site_id' => $site->id,
            'type' => 'about',
            'position' => 1,
            'visible' => true,
            'content_json' => [
                'heading' => 'Our Story',
                'sentences' => [
                    // 1. Verified numerical price + quantity + date
                    ['text' => 'Enjoy a 60 min Swedish Massage for ₹1,500, serving since 15 Jan 2020.', 'fact_ids' => [$priceFact->id]],
                    // 2. Verified phone
                    ['text' => 'Book by calling +91 98765 43210.', 'fact_ids' => [$phoneFact->id]],
                    // 3. Marketing wording (kept separate from Trust Score denominator)
                    ['text' => 'Step into a peaceful space crafted for quiet rest.', 'fact_ids' => []],
                    // 4. Unsupported numerical claim (15 must NOT substring-match 1500; 25% unsupported)
                    ['text' => 'Save 25% on your 1st visit or pay ₹150.', 'fact_ids' => [$priceFact->id]],
                    // 5. Unsupported date & fake phone
                    ['text' => 'Special event on 2026-12-31 — call +91 99999 00000.', 'fact_ids' => [$phoneFact->id]],
                ],
            ],
        ]);

        $result = (new FactChecker())->checkSite($site);

        // 2 verified, 1 wording (excluded from denominator), 2 unsupported => 2 / (2 + 2) * 100 = 50.0%
        $this->assertSame(2, $result['verified_count']);
        $this->assertSame(1, $result['wording_count']);
        $this->assertSame(2, $result['unsupported_count']);
        $this->assertSame(50.0, $result['trust_score']);

        $checked = $site->fresh('sections')->sections->first()->content_json['sentences'];
        $this->assertSame('verified', $checked[0]['status']);
        $this->assertSame('verified', $checked[1]['status']);
        $this->assertSame('wording', $checked[2]['status']);
        $this->assertSame('unsupported', $checked[3]['status']);
        $this->assertSame('unsupported', $checked[4]['status']);

        $this->assertContains('25%', $checked[3]['unmatched_tokens']);
        $this->assertContains('1st', $checked[3]['unmatched_tokens']);
        $this->assertContains('₹150', $checked[3]['unmatched_tokens']);
        $this->assertContains('2026-12-31', $checked[4]['unmatched_tokens']);

        // Verification results persisted in fact_audit
        $this->assertDatabaseHas('fact_audit', [
            'site_id' => $site->id,
            'action' => 'claim_flagged',
            'by' => 'fact_checker',
        ]);
        $this->assertDatabaseHas('fact_audit', [
            'site_id' => $site->id,
            'action' => 'trust_checked',
            'by' => 'fact_checker',
        ]);
    }

    public function test_editor_recheck_structured_field_warnings_and_audit_history(): void
    {
        $project = Project::create(['business_name' => 'Amber Cafe', 'status' => 'generated']);
        $fact = Fact::create([
            'project_id' => $project->id,
            'field' => 'hours',
            'value' => 'Open 9am to 9pm',
            'normalized_value' => 'open 9am to 9pm',
            'status' => 'confirmed',
        ]);

        $site = Site::create([
            'project_id' => $project->id,
            'slug' => 'amber-cafe-trust',
            'theme' => 'fresh-minimal',
        ]);

        $hero = Section::create([
            'site_id' => $site->id,
            'type' => 'hero',
            'position' => 1,
            'visible' => true,
            'content_json' => [
                'headline' => 'Amber Cafe',
                'tagline' => 'Freshly brewed coffee',
                'sentences' => [
                    ['text' => 'Open 9am to 9pm daily.', 'fact_ids' => [$fact->id]],
                ],
            ],
        ]);

        // Edit hero tagline with an unconfirmed year claim (structured field warning) + unverified sentence claim
        $editRes = $this->patchJson(route('projects.editor.sections.update', [$project->token, $hero->id]), [
            'content' => [
                'headline' => 'Amber Cafe',
                'tagline' => 'Serving since 1998',
                'sentences' => [
                    ['text' => 'Open 9am to 9pm daily.', 'fact_ids' => [$fact->id]],
                    ['text' => 'Offering 10% student discount.', 'fact_ids' => []],
                ],
            ],
        ])->assertOk();

        $editRes->assertJsonPath('summary.trust_score', 50);
        $editRes->assertJsonPath('summary.field_warnings.0.field', 'tagline');
        $editRes->assertJsonPath('summary.field_warnings.0.unmatched_tokens.0', '1998');

        // Confirm the unsupported sentence -> creates user_provided fact + user_confirmed audit
        $this->postJson(route('projects.editor.sentences.confirm', [$project->token, $hero->id, 1]))
            ->assertOk()
            ->assertJsonPath('summary.trust_score', 100);

        $this->assertDatabaseHas('fact_audit', [
            'action' => 'user_confirmed',
            'new_value' => 'Offering 10% student discount.',
            'by' => 'user',
        ]);

        // Add another sentence and remove it -> logs claim_removed
        $this->patchJson(route('projects.editor.sections.update', [$project->token, $hero->id]), [
            'content' => [
                'headline' => 'Amber Cafe',
                'tagline' => 'Freshly brewed coffee',
                'sentences' => [
                    ['text' => 'Open 9am to 9pm daily.', 'fact_ids' => [$fact->id]],
                    ['text' => 'Rated 5 stars in 2025.', 'fact_ids' => []],
                ],
            ],
        ])->assertOk();

        $this->deleteJson(route('projects.editor.sentences.remove', [$project->token, $hero->id, 1]))
            ->assertOk()
            ->assertJsonPath('summary.unsupported_count', 0);

        $this->assertDatabaseHas('fact_audit', [
            'site_id' => $site->id,
            'section_id' => $hero->id,
            'action' => 'claim_removed',
            'old_value' => 'Rated 5 stars in 2025.',
            'by' => 'user',
        ]);

        // Manual recheck endpoint returns summary & audits
        $this->postJson(route('projects.editor.recheck', $project->token))
            ->assertOk()
            ->assertJsonPath('summary.trust_score', 100)
            ->assertJsonStructure(['summary', 'sections', 'audits']);

        $this->assertGreaterThan(0, FactAudit::query()->where('site_id', $site->id)->count());
    }
}
