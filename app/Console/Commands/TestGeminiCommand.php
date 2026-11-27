<?php

namespace App\Console\Commands;

use App\Services\GeminiClient;
use Illuminate\Console\Command;
use Throwable;

class TestGeminiCommand extends Command
{
    protected $signature = 'gemini:test';

    protected $description = 'Verify GeminiClient text and JSON mode against the configured Gemini API key';

    public function handle(GeminiClient $gemini): int
    {
        if (! $gemini->isConfigured()) {
            $this->warn('GEMINI_API_KEY is not set in .env. Skipping live API call.');

            return self::SUCCESS;
        }

        try {
            $text = $gemini->generateText('Reply with exactly: OK');
            $this->info("Text mode OK: {$text}");

            $json = $gemini->generateJson(
                'Return a JSON object with keys "status" (string "ok") and "app" (string "ai-website-builder").'
            );
            $this->info('JSON mode OK: '.json_encode($json));

            return self::SUCCESS;
        } catch (Throwable $e) {
            $this->error('Gemini test failed: '.$e->getMessage());

            return self::FAILURE;
        }
    }
}
