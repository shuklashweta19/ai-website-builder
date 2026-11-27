<?php

namespace Tests\Feature;

use App\Models\Candidate;
use App\Models\Fact;
use App\Models\FactAudit;
use App\Models\MenuItem;
use App\Models\Project;
use App\Models\Section;
use App\Models\Site;
use App\Models\Source;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

class ModelsAndSchemaTest extends TestCase
{
    use DatabaseTransactions;

    public function test_all_eight_tables_and_model_relationships_work_with_mysql(): void
    {
        $project = Project::create([
            'business_name' => 'Serene Lotus Spa',
            'city' => 'Pune',
            'status' => 'draft',
        ]);

        $this->assertNotEmpty($project->token);

        $source = Source::create([
            'project_id' => $project->id,
            'type' => 'pdf',
            'label' => 'price-list.pdf',
            'path' => 'projects/'.$project->id.'/price-list.pdf',
            'status' => 'ok',
            'raw_text' => 'Swedish Massage Rs 1500',
            'ai_response_json' => ['facts' => []],
        ]);

        $candidate = Candidate::create([
            'project_id' => $project->id,
            'source_id' => $source->id,
            'name' => 'Serene Lotus Spa',
            'address' => 'Koregaon Park, Pune',
            'phone' => '+919876543210',
            'selected' => true,
        ]);

        $fact = Fact::create([
            'project_id' => $project->id,
            'source_id' => $source->id,
            'field' => 'phone',
            'value' => '+91 98765 43210',
            'normalized_value' => '+919876543210',
            'confidence' => 0.98,
            'status' => 'confirmed',
        ]);

        $audit = FactAudit::create([
            'fact_id' => $fact->id,
            'action' => 'confirmed',
            'old_value' => null,
            'new_value' => '+91 98765 43210',
            'by' => 'user',
        ]);

        $menuItem = MenuItem::create([
            'project_id' => $project->id,
            'source_id' => $source->id,
            'name' => 'Swedish Massage',
            'price' => '₹1,500',
            'confidence' => 0.92,
            'confirmed' => true,
        ]);

        $site = Site::create([
            'project_id' => $project->id,
            'slug' => 'serene-lotus-spa-'.$project->id,
            'theme' => 'fresh-minimal',
            'trust_score' => 100.00,
        ]);

        $section = Section::create([
            'site_id' => $site->id,
            'type' => 'hero',
            'position' => 1,
            'visible' => true,
            'content_json' => [
                'headline' => 'Serene Lotus Spa',
                'sentences' => [
                    ['text' => 'Call us at +91 98765 43210.', 'fact_ids' => [$fact->id], 'status' => 'verified'],
                ],
            ],
        ]);

        $freshProject = $project->fresh(['sources', 'candidates', 'facts.audits', 'menuItems', 'site.sections']);

        $this->assertCount(1, $freshProject->sources);
        $this->assertCount(1, $freshProject->candidates);
        $this->assertTrue($freshProject->candidates->first()->selected);
        $this->assertCount(1, $freshProject->facts);
        $this->assertSame($audit->id, $freshProject->facts->first()->audits->first()->id);
        $this->assertSame($menuItem->id, $freshProject->menuItems->first()->id);
        $this->assertSame($section->id, $freshProject->site->sections->first()->id);
        $this->assertSame(1, Fact::query()->usable()->where('project_id', $project->id)->count());
    }
}
