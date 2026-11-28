<?php

namespace Tests\Feature;

use App\Models\Fact;
use App\Models\Project;
use App\Models\Section;
use App\Models\Site;
use App\Models\Source;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class EditorAndPreviewTest extends TestCase
{
    use DatabaseTransactions;

    private function seedGeneratedProject(): array
    {
        $project = Project::create([
            'business_name' => 'Serene Lotus Spa',
            'city' => 'Pune',
            'status' => 'generated',
        ]);

        $source = Source::create([
            'project_id' => $project->id,
            'type' => 'pdf',
            'label' => 'price-list.pdf',
            'status' => 'ok',
        ]);

        $aboutFact = Fact::create([
            'project_id' => $project->id,
            'source_id' => $source->id,
            'field' => 'about',
            'value' => 'Calm Ayurvedic spa in Koregaon Park opened in 2019.',
            'normalized_value' => 'calm ayurvedic spa in koregaon park opened in 2019',
            'evidence' => 'Opened in 2019 in Koregaon Park.',
            'status' => 'confirmed',
        ]);

        $phoneFact = Fact::create([
            'project_id' => $project->id,
            'source_id' => $source->id,
            'field' => 'phone',
            'value' => '+91 98765 43210',
            'normalized_value' => '+919876543210',
            'evidence' => 'Call +91 98765 43210',
            'status' => 'confirmed',
        ]);

        $site = Site::create([
            'project_id' => $project->id,
            'slug' => 'serene-lotus-spa-editor',
            'theme' => 'fresh-minimal',
            'trust_score' => 100.00,
        ]);

        $hero = Section::create([
            'site_id' => $site->id,
            'type' => 'hero',
            'position' => 1,
            'visible' => true,
            'content_json' => [
                'headline' => 'Serene Lotus Spa',
                'tagline' => 'Peaceful care in Pune',
                'cta_label' => 'Call us',
                'cta_href' => 'tel:+919876543210',
                'sentences' => [
                    ['text' => 'Call +91 98765 43210 for appointments.', 'fact_ids' => [$phoneFact->id], 'status' => 'verified', 'unmatched_tokens' => []],
                ],
            ],
        ]);

        $about = Section::create([
            'site_id' => $site->id,
            'type' => 'about',
            'position' => 2,
            'visible' => true,
            'content_json' => [
                'heading' => 'About Us',
                'sentences' => [
                    ['text' => 'Opened in 2019 in Koregaon Park.', 'fact_ids' => [$aboutFact->id], 'status' => 'verified', 'unmatched_tokens' => []],
                ],
            ],
        ]);

        return [$project, $site, $hero, $about, $aboutFact, $phoneFact];
    }

    public function test_editor_and_live_preview_render_with_facts_used_and_trust_view(): void
    {
        [$project] = $this->seedGeneratedProject();

        $this->get(route('projects.editor', $project->token))
            ->assertOk()
            ->assertSee('Serene Lotus Spa')
            ->assertSee('Trust Score')
            ->assertSee('Facts used in this section')
            ->assertSee('price-list.pdf');

        $this->get(route('projects.preview', $project->token))
            ->assertOk()
            ->assertSee('Serene Lotus Spa')
            ->assertSee('Opened in 2019 in Koregaon Park.')
            ->assertDontSee('Trust Receipts View:');

        $this->get(route('projects.preview', ['token' => $project->token, 'trust' => 1]))
            ->assertOk()
            ->assertSee('Trust Receipts View:')
            ->assertSee('Verified from: price-list.pdf');
    }

    public function test_manual_edit_flags_fake_claim_and_supports_confirm_or_remove(): void
    {
        [$project, $site, $hero, $about, $aboutFact] = $this->seedGeneratedProject();

        // Typing an unsupported price/year immediately flags the sentence unsupported and lowers trust_score
        $response = $this->patchJson(route('projects.editor.sections.update', [$project->token, $about->id]), [
            'content' => [
                'heading' => 'Our Story',
                'sentences' => [
                    ['text' => 'Opened in 2019 with packages starting at ₹9,999.', 'fact_ids' => [$aboutFact->id]],
                ],
            ],
        ])->assertOk();

        $response->assertJsonPath('summary.unsupported_count', 1);
        $response->assertJsonPath('summary.trust_score', 50);

        $about->refresh();
        $this->assertSame('Our Story', $about->content_json['heading']);
        $this->assertSame('unsupported', $about->content_json['sentences'][0]['status']);

        // Confirming the claim creates a user_provided fact and turns it verified
        $confirmRes = $this->postJson(route('projects.editor.sentences.confirm', [$project->token, $about->id, 0]))
            ->assertOk();

        $confirmRes->assertJsonPath('summary.unsupported_count', 0);
        $confirmRes->assertJsonPath('summary.trust_score', 100);
        $this->assertDatabaseHas('facts', [
            'project_id' => $project->id,
            'value' => 'Opened in 2019 with packages starting at ₹9,999.',
            'status' => 'user_provided',
        ]);

        // Add an unsupported sentence and remove it
        $this->patchJson(route('projects.editor.sections.update', [$project->token, $about->id]), [
            'content' => [
                'heading' => 'Our Story',
                'sentences' => [
                    ['text' => 'Opened in 2019 in Koregaon Park.', 'fact_ids' => [$aboutFact->id]],
                    ['text' => 'Awarded #1 spa in 2025.', 'fact_ids' => []],
                ],
            ],
        ])->assertOk()->assertJsonPath('summary.unsupported_count', 1);

        $this->deleteJson(route('projects.editor.sentences.remove', [$project->token, $about->id, 1]))
            ->assertOk()
            ->assertJsonPath('summary.unsupported_count', 0);
    }

    public function test_visibility_toggle_hides_and_shows_section_in_preview(): void
    {
        [$project, $site, $hero, $about] = $this->seedGeneratedProject();

        $this->patchJson(route('projects.editor.sections.visibility', [$project->token, $about->id]), [
            'visible' => false,
        ])->assertOk();

        $this->assertFalse($about->fresh()->visible);

        $this->get(route('projects.preview', $project->token))
            ->assertOk()
            ->assertDontSee('Opened in 2019 in Koregaon Park.');

        $this->patchJson(route('projects.editor.sections.visibility', [$project->token, $about->id]), [
            'visible' => true,
        ])->assertOk();

        $this->get(route('projects.preview', $project->token))
            ->assertOk()
            ->assertSee('Opened in 2019 in Koregaon Park.');
    }

    public function test_per_section_ai_regeneration_uses_custom_instruction_and_confirmed_facts(): void
    {
        [$project, $site, $hero, $about, $aboutFact] = $this->seedGeneratedProject();

        config()->set('services.gemini.api_key', 'test-key');

        Http::fake([
            'https://generativelanguage.googleapis.com/*' => Http::response([
                'candidates' => [[
                    'content' => ['parts' => [[
                        'text' => json_encode([
                            'type' => 'about',
                            'heading' => 'Welcome to Serene Lotus',
                            'sentences' => [
                                ['text' => 'Since 2019, our Koregaon Park studio has welcomed guests seeking calm care.', 'fact_ids' => [$aboutFact->id]],
                            ],
                        ]),
                    ]]],
                ]],
            ], 200),
        ]);

        $res = $this->postJson(route('projects.editor.sections.regenerate', [$project->token, $about->id]), [
            'instruction' => 'Make it warmer',
        ])->assertOk();

        $res->assertJsonPath('summary.verified_count', 2);
        $res->assertJsonPath('summary.unsupported_count', 0);

        $about->refresh();
        $this->assertSame('Welcome to Serene Lotus', $about->content_json['heading']);

        Http::assertSent(function ($request): bool {
            $prompt = $request['contents'][0]['parts'][0]['text'] ?? '';

            return str_contains($prompt, 'Make it warmer')
                && str_contains($prompt, 'Calm Ayurvedic spa in Koregaon Park opened in 2019.');
        });
    }

    public function test_editor_renders_1280px_desktop_and_390px_mobile_preview_and_hero_deduplicates_tagline(): void
    {
        [$project, $site, $hero] = $this->seedGeneratedProject();

        $duplicateCopy = 'Peaceful Ayurvedic wellness in Pune';
        $content = $hero->content_json;
        $content['tagline'] = $duplicateCopy;
        $content['sentences'] = [
            ['text' => $duplicateCopy.'.', 'fact_ids' => [], 'status' => 'wording', 'unmatched_tokens' => []],
            ['text' => 'Book your appointment today.', 'fact_ids' => [], 'status' => 'wording', 'unmatched_tokens' => []],
        ];
        $hero->update(['content_json' => $content]);

        $this->get(route('projects.editor', $project->token))
            ->assertOk()
            ->assertSee('Desktop 1280px')
            ->assertSee('Mobile 390px')
            ->assertSee('width: 1280px', false)
            ->assertSee('width: 390px', false);

        $previewHtml = $this->get(route('projects.preview', $project->token))
            ->assertOk()
            ->getContent();

        $bodyHtml = strstr($previewHtml, '<body') ?: $previewHtml;
        $this->assertSame(1, substr_count($bodyHtml, $duplicateCopy));
        $this->assertSame(1, substr_count($bodyHtml, 'Book your appointment today.'));
    }
}
