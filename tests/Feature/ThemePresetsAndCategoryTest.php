<?php

namespace Tests\Feature;

use App\Models\Fact;
use App\Models\MenuItem;
use App\Models\Project;
use App\Models\Section;
use App\Models\Site;
use App\Models\Source;
use App\Services\BusinessCategoryDetector;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

class ThemePresetsAndCategoryTest extends TestCase
{
    use DatabaseTransactions;

    public function test_category_detector_maps_hardware_and_cafe_to_distinct_presets(): void
    {
        $detector = app(BusinessCategoryDetector::class);

        $hardware = Project::create(['business_name' => 'Rajesh Hardware & Industrial Supply', 'city' => 'Pune', 'status' => 'review']);
        $hwSource = Source::create(['project_id' => $hardware->id, 'type' => 'pasted', 'label' => 'Notes', 'status' => 'ok']);
        Fact::create([
            'project_id' => $hardware->id,
            'source_id' => $hwSource->id,
            'field' => 'service',
            'value' => 'Steel pipes, electrical tools, bolts and industrial fasteners',
            'normalized_value' => 'steel pipes electrical tools bolts industrial fasteners',
            'status' => 'confirmed',
        ]);

        $cafe = Project::create(['business_name' => 'Bloom Espresso Cafe', 'city' => 'Pune', 'status' => 'review']);
        $cafeSource = Source::create(['project_id' => $cafe->id, 'type' => 'pasted', 'label' => 'Menu', 'status' => 'ok']);
        MenuItem::create([
            'project_id' => $cafe->id,
            'source_id' => $cafeSource->id,
            'name' => 'Single-Origin Latte',
            'price' => '₹180',
            'confirmed' => true,
        ]);

        $this->assertSame('Hardware/Industrial', $detector->detect($hardware));
        $this->assertSame('industrial', $detector->suggestPreset($hardware));

        $this->assertSame('Cafe/Restaurant', $detector->detect($cafe));
        $this->assertSame('fresh-minimal', $detector->suggestPreset($cafe));
    }

    public function test_review_confirms_business_category_and_editor_switches_theme_presets_with_distinct_rendered_sites(): void
    {
        $hardware = Project::create(['business_name' => 'Apex Hardware & Tools', 'city' => 'Pune', 'status' => 'review']);
        $hwSite = Site::create(['project_id' => $hardware->id, 'slug' => 'apex-hardware-test', 'theme' => 'fresh-minimal', 'published_at' => now()]);
        Section::create([
            'site_id' => $hwSite->id,
            'type' => 'hero',
            'position' => 1,
            'visible' => true,
            'content_json' => ['headline' => 'Apex Hardware & Tools', 'tagline' => 'Heavy-duty fasteners and steel', 'sentences' => []],
        ]);

        // Review renders "What kind of business is this?" with chip options and pre-detected category
        $this->get(route('projects.review', $hardware->token))
            ->assertOk()
            ->assertSee('What kind of business is this?')
            ->assertSee('Hardware/Industrial')
            ->assertSee('Cafe/Restaurant');

        // Confirming category stores user_provided business_category fact and maps preset -> industrial
        $this->post(route('projects.review.category', $hardware->token), [
            'category' => 'Hardware/Industrial',
        ])->assertRedirect();

        $this->assertDatabaseHas('facts', [
            'project_id' => $hardware->id,
            'field' => 'business_category',
            'value' => 'Hardware/Industrial',
            'status' => 'user_provided',
        ]);
        $this->assertSame('industrial', $hwSite->fresh()->theme);

        // Public hardware site loads ONLY Barlow Condensed + Inter fonts and industrial charcoal/orange CSS tokens
        $hwHtml = $this->get('/s/apex-hardware-test')->assertOk()->getContent();
        $this->assertStringContainsString('data-theme="industrial"', $hwHtml);
        $this->assertStringContainsString('Barlow+Condensed', $hwHtml);
        $this->assertStringNotContainsString('Cormorant+Garamond', $hwHtml);
        $this->assertStringContainsString('--site-primary: #F97316;', $hwHtml);
        $this->assertStringContainsString('--site-heading-transform: uppercase;', $hwHtml);

        // Create a Cafe project with fresh-minimal preset and compare rendered output
        $cafe = Project::create(['business_name' => 'Mossy Cup Cafe', 'city' => 'Pune', 'status' => 'published']);
        $cafeSite = Site::create(['project_id' => $cafe->id, 'slug' => 'mossy-cup-cafe-test', 'theme' => 'fresh-minimal', 'published_at' => now()]);
        Section::create([
            'site_id' => $cafeSite->id,
            'type' => 'hero',
            'position' => 1,
            'visible' => true,
            'content_json' => ['headline' => 'Mossy Cup Cafe', 'tagline' => 'Artisan pour-overs daily', 'sentences' => []],
        ]);

        $cafeHtml = $this->get('/s/mossy-cup-cafe-test')->assertOk()->getContent();
        $this->assertStringContainsString('data-theme="fresh-minimal"', $cafeHtml);
        $this->assertStringContainsString('Cormorant+Garamond', $cafeHtml);
        $this->assertStringNotContainsString('Barlow+Condensed', $cafeHtml);
        $this->assertStringContainsString('--site-primary: #0F766E;', $cafeHtml);
        $this->assertStringContainsString('--site-radius: 24px;', $cafeHtml);

        // Editor can switch preset live via PATCH /editor/theme (e.g., to bold-studio dark mode)
        $this->patchJson(route('projects.editor.theme', $cafe->token), [
            'theme' => 'bold-studio',
        ])->assertOk()->assertJsonPath('theme', 'bold-studio');

        $this->assertSame('bold-studio', $cafeSite->fresh()->theme);

        $boldHtml = $this->get(route('projects.preview', $cafe->token))->assertOk()->getContent();
        $this->assertStringContainsString('data-theme="bold-studio"', $boldHtml);
        $this->assertStringContainsString('data-site-dark="true"', $boldHtml);
        $this->assertStringContainsString('Space+Grotesk', $boldHtml);
        $this->assertStringContainsString('--site-bg: #0B0B0F;', $boldHtml);
        $this->assertStringContainsString('--site-primary: #FACC15;', $boldHtml);
    }

    public function test_builder_dark_mode_shell_persists_and_site_dark_switch_stays_independent(): void
    {
        $project = Project::create(['business_name' => 'Luna Bakery', 'city' => 'Pune', 'status' => 'published']);
        $site = Site::create(['project_id' => $project->id, 'slug' => 'luna-bakery-dark-test', 'theme' => 'fresh-minimal', 'published_at' => now()]);
        Section::create([
            'site_id' => $site->id,
            'type' => 'hero',
            'position' => 1,
            'visible' => true,
            'content_json' => ['headline' => 'Luna Bakery', 'tagline' => 'Sourdough daily', 'sentences' => []],
        ]);

        // Builder shell includes anti-flash theme script, header toggle, and semantic CSS variables across steps
        foreach ([
            route('projects.create'),
            route('projects.sources', $project->token),
            route('projects.review', $project->token),
            route('projects.generating', $project->token),
            route('projects.editor', $project->token),
            route('projects.published', $project->token),
        ] as $builderUrl) {
            $html = $this->get($builderUrl)->assertOk()->getContent();
            $this->assertStringContainsString('id="builder-theme-toggle"', $html);
            $this->assertStringContainsString('localStorage.getItem(\'builder-theme\')', $html);
            $this->assertStringContainsString('meta name="color-scheme" content="light dark"', $html);
        }

        // Public site defaults to light preset tokens and never loads the builder toggle
        $lightSiteHtml = $this->get('/s/luna-bakery-dark-test')->assertOk()->getContent();
        $this->assertStringContainsString('data-site-dark="false"', $lightSiteHtml);
        $this->assertStringContainsString('linear-gradient(145deg, #CCEBE7 0%, #F7FAF7 60%', $lightSiteHtml);
        $this->assertStringNotContainsString('builder-theme-toggle', $lightSiteHtml);

        // Editor can toggle "Dark version of this site" and persist sites.dark_mode = true
        $this->patchJson(route('projects.editor.theme', $project->token), [
            'dark_mode' => true,
        ])->assertOk()->assertJsonPath('dark_mode', true);

        $this->assertTrue((bool) $site->fresh()->dark_mode);

        $darkSiteHtml = $this->get('/s/luna-bakery-dark-test')->assertOk()->getContent();
        $this->assertStringContainsString('data-site-dark="true"', $darkSiteHtml);
        $this->assertStringContainsString('--site-bg: #0D1917;', $darkSiteHtml);
        $this->assertStringContainsString('linear-gradient(145deg, #163833 0%, #0D1917 60%', $darkSiteHtml);

        // Preview iframe supports live ?dark=0 / ?dark=1 overrides
        $this->get(route('projects.preview', ['token' => $project->token, 'dark' => 0]))
            ->assertOk()
            ->assertSee('data-site-dark="false"', false);
    }
}
