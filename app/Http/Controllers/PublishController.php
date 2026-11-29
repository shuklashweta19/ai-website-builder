<?php

namespace App\Http\Controllers;

use App\Models\Project;
use App\Models\Site;
use App\Models\Source;
use App\Services\FactChecker;
use App\Services\LaunchKit;
use App\Services\StaticSiteExporter;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class PublishController extends Controller
{
    public function publish(
        Request $request,
        string $token,
        LaunchKit $launchKit,
        FactChecker $factChecker
    ): RedirectResponse {
        $project = Project::query()
            ->where('token', $token)
            ->with('site.sections')
            ->firstOrFail();

        $site = $project->site;
        if (! $site) {
            return redirect()
                ->route('projects.generating', $project->token)
                ->with('status', 'Generate a website draft before publishing.');
        }

        $data = $request->validate([
            'slug' => ['nullable', 'string', 'max:120', 'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/'],
        ]);

        $desiredSlug = ! empty($data['slug'])
            ? $data['slug']
            : ($site->slug ?: $project->business_name);

        $uniqueSlug = $launchKit->generateUniqueSlug($desiredSlug, $site->id);

        $factChecker->checkSite($site);

        $site->update([
            'slug' => $uniqueSlug,
            'published_at' => now(),
        ]);

        $project->update(['status' => 'published']);

        return redirect()
            ->route('projects.published', $project->token)
            ->with('status', 'Your website is live!');
    }

    public function published(string $token, LaunchKit $launchKit, FactChecker $factChecker): View|RedirectResponse
    {
        $project = Project::query()
            ->where('token', $token)
            ->with(['site.sections'])
            ->firstOrFail();

        $site = $project->site;
        if (! $site || $site->published_at === null) {
            return redirect()
                ->route('projects.editor', $project->token)
                ->with('status', 'Publish your website from the editor first.');
        }

        $publicUrl = $launchKit->publicUrl($site);
        $whatsAppMessage = $launchKit->whatsAppMessage($project, $site, $publicUrl);
        $summary = $factChecker->summarizeSite($site);

        return view('projects.published', [
            'project' => $project,
            'site' => $site,
            'publicUrl' => $publicUrl,
            'qrSvg' => $launchKit->qrSvg($publicUrl, 220),
            'whatsAppMessage' => $whatsAppMessage,
            'whatsAppUrl' => $launchKit->whatsAppShareUrl($whatsAppMessage),
            'summary' => $summary,
        ]);
    }

    public function qrDownload(string $token, LaunchKit $launchKit): Response
    {
        $project = Project::query()->where('token', $token)->with('site')->firstOrFail();
        $site = $project->site;

        if (! $site || $site->published_at === null) {
            abort(404);
        }

        $publicUrl = $launchKit->publicUrl($site);
        $svg = $launchKit->qrSvg($publicUrl, 400);

        return response($svg, 200, [
            'Content-Type' => 'image/svg+xml',
            'Content-Disposition' => "attachment; filename=\"{$site->slug}-qr.svg\"",
        ]);
    }

    public function downloadZip(string $token, StaticSiteExporter $exporter): BinaryFileResponse
    {
        $project = Project::query()
            ->where('token', $token)
            ->with(['sources', 'site'])
            ->firstOrFail();

        $site = $project->site;
        if (! $site || $site->published_at === null) {
            abort(404);
        }

        $zipPath = $exporter->exportZip($project, $site);

        return response()->download(
            $zipPath,
            "{$site->slug}-website.zip",
            ['Content-Type' => 'application/zip']
        )->deleteFileAfterSend(true);
    }

    public function poster(string $token, LaunchKit $launchKit): View|RedirectResponse
    {
        $project = Project::query()
            ->where('token', $token)
            ->with(['site.sections'])
            ->firstOrFail();

        $site = $project->site;
        if (! $site || $site->published_at === null) {
            return redirect()->route('projects.editor', $project->token);
        }

        $publicUrl = $launchKit->publicUrl($site);

        return view('projects.poster', [
            'project' => $project,
            'site' => $site,
            'publicUrl' => $publicUrl,
            'qrSvg' => $launchKit->qrSvg($publicUrl, 260),
            'details' => $launchKit->posterDetails($project, $site),
        ]);
    }

    public function showPublic(string $slug): View
    {
        $site = Site::query()
            ->where('slug', $slug)
            ->whereNotNull('published_at')
            ->with([
                'project.sources',
                'sections' => fn ($q) => $q->where('visible', true)->orderBy('position'),
            ])
            ->firstOrFail();

        $project = $site->project;

        // Only pass public-safe visible sections & confirmed image sources (never expose raw_text, API keys, or project token).
        $imagesById = $project->sources
            ->where('type', 'image')
            ->where('status', 'ok')
            ->keyBy('id');

        return view('sites.show', [
            'project' => $project,
            'site' => $site,
            'sections' => $site->sections,
            'usableFacts' => collect(),
            'imagesById' => $imagesById,
            'trustMode' => false,
            'isPreview' => false,
        ]);
    }

    public function publicMedia(string $slug, Source $source): BinaryFileResponse
    {
        $site = Site::query()
            ->where('slug', $slug)
            ->whereNotNull('published_at')
            ->with(['sections' => fn ($q) => $q->where('visible', true)])
            ->firstOrFail();

        if ($source->project_id !== $site->project_id || $source->type !== 'image' || $source->status !== 'ok') {
            abort(404);
        }

        // Verify this image is actually referenced by a visible section on the published site.
        $allowedImageIds = [];
        foreach ($site->sections as $section) {
            $content = is_array($section->content_json) ? $section->content_json : [];
            if (! empty($content['hero_source_id'])) {
                $allowedImageIds[] = (int) $content['hero_source_id'];
            }
            foreach (($content['source_ids'] ?? []) as $sid) {
                $allowedImageIds[] = (int) $sid;
            }
        }

        if (! in_array($source->id, $allowedImageIds, true)) {
            abort(404);
        }

        if (empty($source->path) || ! Storage::disk('local')->exists($source->path)) {
            abort(404);
        }

        return response()->file(Storage::disk('local')->path($source->path));
    }
}
