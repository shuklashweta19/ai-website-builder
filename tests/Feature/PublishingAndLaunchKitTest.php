<?php

namespace Tests\Feature;

use App\Models\Fact;
use App\Models\Project;
use App\Models\Section;
use App\Models\Site;
use App\Models\Source;
use App\Services\LaunchKit;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class PublishingAndLaunchKitTest extends TestCase
{
    use DatabaseTransactions;

    public function test_unique_slug_handles_duplicate_business_names(): void
    {
        $p1 = Project::create(['business_name' => 'Lotus Studio', 'status' => 'generated']);
        $s1 = Site::create(['project_id' => $p1->id, 'slug' => 'lotus-studio', 'theme' => 'fresh-minimal']);

        $kit = new LaunchKit();
        $this->assertSame('lotus-studio', $kit->generateUniqueSlug('Lotus Studio', $s1->id));
        $this->assertSame('lotus-studio-2', $kit->generateUniqueSlug('Lotus Studio'));

        $p2 = Project::create(['business_name' => 'Lotus Studio', 'status' => 'generated']);
        Site::create(['project_id' => $p2->id, 'slug' => 'lotus-studio-2', 'theme' => 'fresh-minimal']);

        $this->assertSame('lotus-studio-3', $kit->generateUniqueSlug('Lotus Studio'));
    }

    public function test_publish_hides_hidden_sections_isolates_private_data_and_serves_launch_kit(): void
    {
        Storage::fake('local');

        $project = Project::create([
            'business_name' => 'Kaveri Florist',
            'city' => 'Pune',
            'status' => 'generated',
        ]);

        $imgPath = "projects/{$project->id}/shop.png";
        $secretPdfPath = "projects/{$project->id}/private.pdf";
        Storage::disk('local')->put($imgPath, base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+a8b0AAAAASUVORK5CYII='));
        Storage::disk('local')->put($secretPdfPath, '%PDF-1.4 secret');

        $imgSource = Source::create([
            'project_id' => $project->id,
            'type' => 'image',
            'label' => 'shop.png',
            'path' => $imgPath,
            'status' => 'ok',
            'raw_text' => 'PRIVATE_RAW_SOURCE_TEXT_DO_NOT_LEAK',
        ]);

        $pdfSource = Source::create([
            'project_id' => $project->id,
            'type' => 'pdf',
            'label' => 'private.pdf',
            'path' => $secretPdfPath,
            'status' => 'ok',
            'raw_text' => 'ANOTHER_PRIVATE_RAW_TEXT',
        ]);

        $phoneFact = Fact::create([
            'project_id' => $project->id,
            'source_id' => $pdfSource->id,
            'field' => 'phone',
            'value' => '+91 98220 55443',
            'normalized_value' => '+919822055443',
            'status' => 'confirmed',
        ]);

        $hoursFact = Fact::create([
            'project_id' => $project->id,
            'source_id' => $pdfSource->id,
            'field' => 'hours',
            'value' => 'Mon-Sun 8am-9pm',
            'normalized_value' => 'mon-sun 8am-9pm',
            'status' => 'confirmed',
        ]);

        $site = Site::create([
            'project_id' => $project->id,
            'slug' => 'kaveri-florist',
            'theme' => 'fresh-minimal',
            'trust_score' => 100.00,
        ]);

        Section::create([
            'site_id' => $site->id,
            'type' => 'navbar',
            'position' => 1,
            'visible' => true,
            'content_json' => ['brand_name' => 'Kaveri Florist', 'links' => [], 'sentences' => []],
        ]);

        Section::create([
            'site_id' => $site->id,
            'type' => 'hero',
            'position' => 2,
            'visible' => true,
            'content_json' => [
                'headline' => 'Kaveri Florist',
                'tagline' => 'Fresh daily blooms in Pune',
                'hero_source_id' => $imgSource->id,
                'sentences' => [
                    ['text' => 'Open Mon-Sun 8am-9pm.', 'fact_ids' => [$hoursFact->id]],
                ],
            ],
        ]);

        Section::create([
            'site_id' => $site->id,
            'type' => 'about',
            'position' => 3,
            'visible' => false,
            'content_json' => [
                'heading' => 'Hidden About Section',
                'sentences' => [
                    ['text' => 'THIS_HIDDEN_SECTION_MUST_NOT_APPEAR', 'fact_ids' => []],
                ],
            ],
        ]);

        Section::create([
            'site_id' => $site->id,
            'type' => 'contact',
            'position' => 4,
            'visible' => true,
            'content_json' => [
                'heading' => 'Contact',
                'phone' => '+91 98220 55443',
                'sentences' => [
                    ['text' => 'Call +91 98220 55443.', 'fact_ids' => [$phoneFact->id]],
                ],
            ],
        ]);

        // Unpublished site must return 404
        $this->get('/s/kaveri-florist')->assertNotFound();

        // Publish
        $this->post(route('projects.publish', $project->token))
            ->assertRedirect(route('projects.published', $project->token));

        $site->refresh();
        $this->assertNotNull($site->published_at);
        $this->assertSame('published', $project->fresh()->status);

        // Public site renders visible sections, hides hidden section, and never leaks token or private raw_text
        $publicResponse = $this->get('/s/kaveri-florist')->assertOk();
        $publicResponse->assertSee('Kaveri Florist')
            ->assertSee('Fresh daily blooms in Pune')
            ->assertSee('+91 98220 55443')
            ->assertSee('/s/kaveri-florist/media/'.$imgSource->id)
            ->assertDontSee('THIS_HIDDEN_SECTION_MUST_NOT_APPEAR')
            ->assertDontSee('Hidden About Section')
            ->assertDontSee($project->token)
            ->assertDontSee('PRIVATE_RAW_SOURCE_TEXT_DO_NOT_LEAK')
            ->assertDontSee('ANOTHER_PRIVATE_RAW_TEXT');

        // Public media serves referenced hero image, blocks non-image pdf source
        $this->get(route('sites.media', [$site->slug, $imgSource->id]))->assertOk();
        $this->get(route('sites.media', [$site->slug, $pdfSource->id]))->assertNotFound();

        // Published Launch Kit renders QR SVG, WhatsApp message, and links
        $this->get(route('projects.published', $project->token))
            ->assertOk()
            ->assertSee('<svg', false)
            ->assertSee('/s/kaveri-florist')
            ->assertSee('Mon-Sun 8am-9pm')
            ->assertSee('+91 98220 55443');

        // Downloadable QR SVG
        $this->get(route('projects.published.qr', $project->token))
            ->assertOk()
            ->assertHeader('Content-Type', 'image/svg+xml');

        // Print-friendly poster page
        $this->get(route('projects.poster', $project->token))
            ->assertOk()
            ->assertSee('Print / Save as PDF')
            ->assertSee('window.print()', false)
            ->assertSee('<svg', false)
            ->assertSee('Kaveri Florist');
    }

    public function test_public_urls_qr_and_whatsapp_message_use_config_app_url(): void
    {
        config()->set('app.url', 'https://mycustomdomain.example');

        $project = Project::create([
            'business_name' => 'Deccan Roasters',
            'city' => 'Pune',
            'status' => 'generated',
        ]);

        $source = Source::create([
            'project_id' => $project->id,
            'type' => 'website',
            'label' => 'deccanroasters.in',
            'status' => 'ok',
        ]);

        Fact::create([
            'project_id' => $project->id,
            'source_id' => $source->id,
            'field' => 'phone',
            'value' => '+91 98220 12345',
            'normalized_value' => '+919822012345',
            'status' => 'confirmed',
        ]);

        $site = Site::create([
            'project_id' => $project->id,
            'slug' => 'deccan-roasters',
            'theme' => 'fresh-minimal',
            'trust_score' => 100.00,
        ]);

        Section::create([
            'site_id' => $site->id,
            'type' => 'hero',
            'position' => 1,
            'visible' => true,
            'content_json' => [
                'headline' => 'Deccan Roasters',
                'tagline' => 'Small-batch coffee in Pune',
                'sentences' => [],
            ],
        ]);

        $this->post(route('projects.publish', $project->token))->assertRedirect();

        $expectedUrl = 'https://mycustomdomain.example/s/deccan-roasters';
        $kit = app(LaunchKit::class);
        $this->assertSame($expectedUrl, $kit->publicUrl($site));

        $waMessage = $kit->whatsAppMessage($project, $site, $expectedUrl);
        $this->assertStringContainsString($expectedUrl, $waMessage);
        $this->assertStringContainsString(rawurlencode($expectedUrl), $kit->whatsAppShareUrl($waMessage));

        $this->get(route('projects.published', $project->token))
            ->assertOk()
            ->assertSee($expectedUrl)
            ->assertSee('wa.me/?text=');

        $this->get(route('projects.published.qr', $project->token))
            ->assertOk()
            ->assertHeader('Content-Type', 'image/svg+xml');

        $this->get(route('projects.poster', $project->token))
            ->assertOk()
            ->assertSee($expectedUrl);
    }

    public function test_download_website_zip_contains_standalone_html_relative_images_readme_and_no_private_data(): void
    {
        Storage::fake('local');

        $project = Project::create([
            'business_name' => 'Tara Spices',
            'city' => 'Pune',
            'status' => 'generated',
        ]);

        $heroImgPath = "projects/{$project->id}/spices-hero.png";
        $galleryImgPath = "projects/{$project->id}/spices-jar.png";
        $secretPdfPath = "projects/{$project->id}/internal-notes.pdf";
        $pngBytes = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+a8b0AAAAASUVORK5CYII=');

        Storage::disk('local')->put($heroImgPath, $pngBytes);
        Storage::disk('local')->put($galleryImgPath, $pngBytes);
        Storage::disk('local')->put($secretPdfPath, '%PDF-1.4 confidential');

        $heroSource = Source::create([
            'project_id' => $project->id,
            'type' => 'image',
            'label' => 'spices-hero.png',
            'path' => $heroImgPath,
            'status' => 'ok',
            'raw_text' => 'PRIVATE_RAW_HERO_NOTE',
        ]);

        $gallerySource = Source::create([
            'project_id' => $project->id,
            'type' => 'image',
            'label' => 'spices-jar.png',
            'path' => $galleryImgPath,
            'status' => 'ok',
            'raw_text' => 'PRIVATE_RAW_GALLERY_NOTE',
        ]);

        Source::create([
            'project_id' => $project->id,
            'type' => 'pdf',
            'label' => 'internal-notes.pdf',
            'path' => $secretPdfPath,
            'status' => 'ok',
            'raw_text' => 'PRIVATE_PDF_SOURCE_TEXT',
        ]);

        $site = Site::create([
            'project_id' => $project->id,
            'slug' => 'tara-spices-zip',
            'theme' => 'fresh-minimal',
            'published_at' => now(),
            'trust_score' => 100.00,
        ]);

        Section::create([
            'site_id' => $site->id,
            'type' => 'hero',
            'position' => 1,
            'visible' => true,
            'content_json' => [
                'headline' => 'Tara Spices',
                'tagline' => 'Single-estate masalas in Pune',
                'hero_source_id' => $heroSource->id,
                'sentences' => [],
            ],
        ]);

        Section::create([
            'site_id' => $site->id,
            'type' => 'gallery',
            'position' => 2,
            'visible' => true,
            'content_json' => [
                'heading' => 'Inside our store',
                'source_ids' => [$gallerySource->id],
                'sentences' => [],
            ],
        ]);

        $this->get(route('projects.published', $project->token))
            ->assertOk()
            ->assertSee('Download website (ZIP)')
            ->assertSee(route('projects.published.download', $project->token));

        $response = $this->get(route('projects.published.download', $project->token));
        $response->assertOk();
        $response->assertHeader('Content-Type', 'application/zip');

        $binaryResponse = $response->baseResponse;
        $this->assertInstanceOf(\Symfony\Component\HttpFoundation\BinaryFileResponse::class, $binaryResponse);
        $tempZipPath = $binaryResponse->getFile()->getPathname();
        $this->assertFileExists($tempZipPath);

        $zip = new \ZipArchive();
        $this->assertTrue($zip->open($tempZipPath) === true);

        $indexHtml = $zip->getFromName('index.html');
        $readmeTxt = $zip->getFromName('README.txt');
        $zipHeroBytes = $zip->getFromName('images/spices-hero.png');
        $zipGalleryBytes = $zip->getFromName('images/spices-jar.png');

        $this->assertIsString($indexHtml);
        $this->assertIsString($readmeTxt);
        $this->assertSame($pngBytes, $zipHeroBytes);
        $this->assertSame($pngBytes, $zipGalleryBytes);
        $this->assertFalse($zip->locateName('images/internal-notes.pdf'));
        $zip->close();

        // Check standalone HTML structure, inlined CSS, Google Fonts, relative paths, and privacy
        $this->assertStringContainsString('Tara Spices', $indexHtml);
        $this->assertStringContainsString('https://fonts.googleapis.com/css2?family=Cormorant+Garamond', $indexHtml);
        $this->assertStringContainsString('<style>', $indexHtml);
        $this->assertStringContainsString('--site-primary: #0F766E;', $indexHtml);
        $this->assertStringContainsString('src="images/spices-hero.png"', $indexHtml);
        $this->assertStringContainsString('src="images/spices-jar.png"', $indexHtml);
        $this->assertStringContainsString('data-lightbox-src="images/spices-jar.png"', $indexHtml);
        $this->assertStringNotContainsString('/s/tara-spices-zip/media/', $indexHtml);
        $this->assertStringNotContainsString('/build/assets/', $indexHtml);
        $this->assertStringNotContainsString('@vite', $indexHtml);
        $this->assertStringNotContainsString($project->token, $indexHtml);
        $this->assertStringNotContainsString('PRIVATE_RAW_HERO_NOTE', $indexHtml);
        $this->assertStringNotContainsString('PRIVATE_RAW_GALLERY_NOTE', $indexHtml);
        $this->assertStringNotContainsString('PRIVATE_PDF_SOURCE_TEXT', $indexHtml);

        $this->assertStringContainsString('index.html', $readmeTxt);
        $this->assertStringContainsString('Netlify', $readmeTxt);
        $this->assertStringContainsString('GitHub Pages', $readmeTxt);

        // Verify deleteFileAfterSend removes the temporary ZIP once streamed
        ob_start();
        $binaryResponse->sendContent();
        ob_end_clean();
        $this->assertFileDoesNotExist($tempZipPath);
    }
}
