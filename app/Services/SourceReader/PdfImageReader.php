<?php

namespace App\Services\SourceReader;

use App\Models\Source;
use App\Services\FactExtractor;
use App\Services\GeminiClient;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

class PdfImageReader
{
    private const ALLOWED_MIME_TYPES = [
        'application/pdf',
        'image/jpeg',
        'image/png',
        'image/webp',
    ];

    public function __construct(
        private readonly GeminiClient $gemini,
        private readonly FactExtractor $extractor
    ) {}

    public function read(Source $source): void
    {
        if (empty($source->path) || ! Storage::disk('local')->exists($source->path)) {
            $this->fail($source, 'Uploaded file could not be found on disk.');

            return;
        }

        $absolutePath = Storage::disk('local')->path($source->path);
        $size = @filesize($absolutePath);
        if ($size === false || $size === 0) {
            $this->fail($source, 'Uploaded file is empty or unreadable.');

            return;
        }

        $mimeType = strtolower((string) (Storage::disk('local')->mimeType($source->path) ?: ''));
        if (! in_array($mimeType, self::ALLOWED_MIME_TYPES, true)) {
            $this->fail($source, "Unsupported file format ({$mimeType}). Please upload a PDF, JPG, PNG, or WEBP.");

            return;
        }

        if (is_array($source->ai_response_json) && isset($source->ai_response_json['facts'])) {
            $decoded = $source->ai_response_json;
        } else {
            if (! $this->gemini->isConfigured()) {
                $this->fail($source, 'Gemini API key is not configured to read PDFs and images yet.');

                return;
            }

            $prompt = implode("\n", [
                'Inspect this business document or photo carefully.',
                'Golden Rule: Extract ONLY facts explicitly visible in the file. Never guess or invent missing text, prices, or numbers.',
                'If the file is blank, corrupted, or completely unreadable/blurry, set "unreadable": true and explain why in "unreadable_reason".',
                'Return strictly JSON with keys:',
                '- "unreadable": boolean',
                '- "unreadable_reason": string|null',
                '- "raw_text": string (concise transcription of visible text)',
                '- "source_date": string|null (YYYY-MM-DD ONLY if a real publication/copyright/print date is visibly printed, else null)',
                '- "facts": array of { "field": string, "value": string, "evidence": string, "confidence": number }',
                '  Allowed fields: business_name, tagline, about, phone, whatsapp, email, address, city, state, hours, service, website, instagram, facebook, testimonial.',
                '  Use "address" ONLY for street-level addresses, never bare city/state names.',
                '  "evidence" must be the exact visible phrase or line supporting the fact.',
                '- "menu_items": array of { "name": string, "price": string|null, "description": string|null } (if this is a menu or price list; empty array otherwise).',
            ]);

            $decoded = $this->gemini->extractFromMedia($absolutePath, $mimeType, $prompt, true);
            if (! is_array($decoded)) {
                throw new RuntimeException('Unexpected non-array response from Gemini media extraction.');
            }
        }

        $unreadable = (bool) ($decoded['unreadable'] ?? false);
        $rawText = trim((string) ($decoded['raw_text'] ?? ''));
        $factsCount = is_array($decoded['facts'] ?? null) ? count($decoded['facts']) : 0;
        $menuCount = is_array($decoded['menu_items'] ?? null) ? count($decoded['menu_items']) : 0;

        if ($unreadable || ($rawText === '' && $factsCount === 0 && $menuCount === 0)) {
            $reason = trim((string) ($decoded['unreadable_reason'] ?? ''));
            $message = $reason !== ''
                ? $reason
                : 'This file appears scanned, blank, or too blurry to read. Please upload a clearer image or enter details manually.';

            $source->update([
                'status' => 'failed',
                'raw_text' => $rawText !== '' ? $rawText : null,
                'ai_response_json' => $decoded,
                'error' => $message,
            ]);

            return;
        }

        $source->update([
            'raw_text' => $rawText,
            'ai_response_json' => $decoded,
            'status' => 'ok',
            'error' => null,
        ]);

        $this->extractor->persistExtraction($source, $decoded);
    }

    private function fail(Source $source, string $message): void
    {
        $source->update([
            'status' => 'failed',
            'error' => $message,
        ]);
    }
}
