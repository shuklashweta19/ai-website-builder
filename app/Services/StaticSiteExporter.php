<?php

namespace App\Services;

use App\Models\Project;
use App\Models\Site;
use App\Models\Source;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use ZipArchive;

class StaticSiteExporter
{
    /**
     * Render the published site as standalone static HTML + relative images/ + README.txt in a temp ZIP.
     */
    public function exportZip(Project $project, Site $site): string
    {
        if (! class_exists(ZipArchive::class)) {
            throw new RuntimeException('PHP ZipArchive extension is required to export website ZIP files.');
        }

        $visibleSections = $site->sections()
            ->where('visible', true)
            ->orderBy('position')
            ->get();

        $approvedImages = $this->resolveApprovedImages($project, $visibleSections);
        $exportImageMap = $this->buildRelativeImageMap($approvedImages);

        $exportImagePaths = [];
        foreach ($exportImageMap as $sourceId => $entry) {
            $exportImagePaths[$sourceId] = $entry['relative_path'];
        }

        $html = view('sites.show', [
            'project' => $project,
            'site' => $site,
            'sections' => $visibleSections,
            'usableFacts' => collect(),
            'imagesById' => $approvedImages,
            'trustMode' => false,
            'isPreview' => false,
            'isExport' => true,
            'exportImagePaths' => $exportImagePaths,
            'inlinedCss' => $this->loadCompiledCss(),
        ])->render();

        $html = $this->sanitizeExportedHtml($html, $project, $site, $exportImagePaths);

        $tmpDir = rtrim(sys_get_temp_dir(), '\\/');
        $zipPath = $tmpDir.DIRECTORY_SEPARATOR.$site->slug.'-'.Str::uuid().'.zip';

        $zip = new ZipArchive();
        $openResult = $zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE);
        if ($openResult !== true) {
            throw new RuntimeException("Unable to create export ZIP archive (code {$openResult}).");
        }

        try {
            $zip->addFromString('index.html', $html);
            $zip->addFromString('README.txt', $this->buildReadme($project, $site));

            foreach ($exportImageMap as $entry) {
                $diskPath = $entry['disk_path'];
                if ($diskPath !== '' && Storage::disk('local')->exists($diskPath)) {
                    $zip->addFromString(
                        $entry['relative_path'],
                        Storage::disk('local')->get($diskPath)
                    );
                }
            }

            $zip->close();
        } catch (\Throwable $e) {
            $zip->close();
            if (is_file($zipPath)) {
                @unlink($zipPath);
            }
            throw $e;
        }

        return $zipPath;
    }

    /**
     * Collect only approved image sources actively referenced by visible site sections.
     *
     * @param  Collection<int, \App\Models\Section>  $visibleSections
     * @return Collection<int, Source>
     */
    private function resolveApprovedImages(Project $project, Collection $visibleSections): Collection
    {
        $referencedIds = [];
        foreach ($visibleSections as $section) {
            $content = is_array($section->content_json) ? $section->content_json : [];
            if (! empty($content['hero_source_id'])) {
                $referencedIds[] = (int) $content['hero_source_id'];
            }
            foreach (($content['source_ids'] ?? []) as $sid) {
                $referencedIds[] = (int) $sid;
            }
        }

        $referencedIds = array_values(array_unique(array_filter($referencedIds)));
        if ($referencedIds === []) {
            return collect();
        }

        return $project->sources()
            ->whereIn('id', $referencedIds)
            ->where('type', 'image')
            ->where('status', 'ok')
            ->get()
            ->filter(fn (Source $source) => ! empty($source->path) && Storage::disk('local')->exists($source->path))
            ->keyBy('id');
    }

    /**
     * Map approved source IDs to clean, collision-free relative paths inside images/.
     *
     * @param  Collection<int, Source>  $approvedImages
     * @return array<int, array{relative_path: string, disk_path: string}>
     */
    private function buildRelativeImageMap(Collection $approvedImages): array
    {
        $map = [];
        $usedNames = [];

        foreach ($approvedImages as $source) {
            $diskExt = pathinfo((string) $source->path, PATHINFO_EXTENSION);
            $rawName = trim((string) ($source->label ?: basename((string) $source->path)));
            $namePart = pathinfo($rawName, PATHINFO_FILENAME);
            $extPart = pathinfo($rawName, PATHINFO_EXTENSION) ?: $diskExt ?: 'png';

            $safeBase = Str::slug($namePart) ?: 'image';
            $safeExt = preg_replace('/[^a-z0-9]/i', '', strtolower($extPart)) ?: 'png';

            $candidate = "{$safeBase}.{$safeExt}";
            $counter = 2;
            while (isset($usedNames[$candidate])) {
                $candidate = "{$safeBase}-{$counter}.{$safeExt}";
                $counter++;
            }
            $usedNames[$candidate] = true;

            $map[(int) $source->id] = [
                'relative_path' => "images/{$candidate}",
                'disk_path' => (string) $source->path,
            ];
        }

        return $map;
    }

    /**
     * Read compiled CSS built by Vite so the exported HTML works completely standalone.
     */
    private function loadCompiledCss(): string
    {
        $manifestPath = public_path('build/manifest.json');
        if (is_file($manifestPath)) {
            $manifest = json_decode((string) file_get_contents($manifestPath), true);
            $cssRelPath = $manifest['resources/css/app.css']['file'] ?? null;
            if (is_string($cssRelPath) && $cssRelPath !== '') {
                $full = public_path('build/'.ltrim($cssRelPath, '/'));
                if (is_file($full)) {
                    return str_ireplace('</style>', '<\/style>', (string) file_get_contents($full));
                }
            }
        }

        $fallbackFiles = glob(public_path('build/assets/app-*.css')) ?: [];
        if ($fallbackFiles !== [] && is_file($fallbackFiles[0])) {
            return str_ireplace('</style>', '<\/style>', (string) file_get_contents($fallbackFiles[0]));
        }

        return '';
    }

    /**
     * Ensure no app-specific URLs, project tokens, or internal IDs remain in static HTML.
     *
     * @param  array<int, string>  $exportImagePaths
     */
    private function sanitizeExportedHtml(string $html, Project $project, Site $site, array $exportImagePaths): string
    {
        foreach ($exportImagePaths as $sourceId => $relativePath) {
            $absoluteMediaUrl = route('sites.media', [$site->slug, $sourceId]);
            $relativeMediaUrl = "/s/{$site->slug}/media/{$sourceId}";
            $html = str_replace([$absoluteMediaUrl, $relativeMediaUrl], $relativePath, $html);
        }

        $publicSiteUrl = rtrim(url("/s/{$site->slug}"), '/');
        $html = str_replace([$publicSiteUrl, "/s/{$site->slug}"], 'index.html', $html);

        if ($project->token !== '') {
            $html = str_replace($project->token, '', $html);
        }

        return $html;
    }

    private function buildReadme(Project $project, Site $site): string
    {
        $name = $project->business_name ?: 'Your Website';

        return implode("\r\n", [
            "{$name} — Static Website Package",
            str_repeat('=', mb_strlen($name) + 27),
            '',
            'Contents:',
            '- index.html : Complete standalone website page (CSS inlined)',
            '- images/    : Approved images referenced by your website',
            '',
            'How to use:',
            '1. Extract this ZIP archive into a folder.',
            '2. Double-click index.html to open and preview the website in any browser.',
            '3. To publish online for free, upload the extracted folder (keep index.html and images/ together)',
            '   to any static hosting provider such as Netlify (Netlify Drop) or GitHub Pages.',
            '',
            "Exported slug: {$site->slug}",
            '',
        ]);
    }
}
