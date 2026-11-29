<?php

namespace App\Jobs;

use App\Models\Source;
use App\Services\FactExtractor;
use App\Services\GeminiClient;
use App\Services\SourceReader\PdfImageReader;
use App\Services\SourceReader\SearchReader;
use App\Services\SourceReader\SocialReader;
use App\Services\SourceReader\WebsiteReader;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
use Throwable;

class ReadSourceJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 2;

    public int $backoff = 5;

    public function __construct(public readonly int $sourceId) {}

    public function handle(
        PdfImageReader $pdfImageReader,
        WebsiteReader $websiteReader,
        SocialReader $socialReader,
        SearchReader $searchReader,
        FactExtractor $factExtractor,
        GeminiClient $gemini
    ): void {
        $source = Source::query()->with('project')->find($this->sourceId);
        if (! $source) {
            return;
        }

        $source->update([
            'status' => 'processing',
            'error' => null,
        ]);

        try {
            match ($source->type) {
                'pdf', 'image' => $pdfImageReader->read($source),
                'website' => $websiteReader->read($source),
                'social' => $socialReader->read($source),
                'search' => $searchReader->read($source),
                'pasted', 'voice' => $this->readUserProvidedText($source, $factExtractor, $gemini),
                default => $source->update([
                    'status' => 'failed',
                    'error' => "Unsupported source type: {$source->type}.",
                ]),
            };
        } catch (Throwable $e) {
            Log::error('Source reading failed', [
                'source_id' => $source->id,
                'type' => $source->type,
                'error' => $e->getMessage(),
            ]);

            $source->update([
                'status' => 'failed',
                'error' => $e->getMessage(),
            ]);
        } finally {
            $this->refreshProjectStatus($source);
        }
    }

    private function readUserProvidedText(Source $source, FactExtractor $factExtractor, GeminiClient $gemini): void
    {
        if (empty($source->raw_text)) {
            $source->update([
                'status' => 'failed',
                'error' => 'No text was provided for this source.',
            ]);

            return;
        }

        if ($gemini->isConfigured()) {
            $factExtractor->extractFromText($source->raw_text, $source, 'Owner-provided notes');
        }

        $source->update([
            'status' => 'ok',
            'error' => null,
        ]);
    }

    private function refreshProjectStatus(Source $source): void
    {
        $project = $source->project;
        if (! $project) {
            return;
        }

        $hasActive = $project->sources()
            ->whereIn('status', ['pending', 'processing'])
            ->exists();

        if (! $hasActive && $project->status === 'reading') {
            $project->update(['status' => 'review']);
        }
    }
}
