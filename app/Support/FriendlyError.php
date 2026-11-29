<?php

namespace App\Support;

use Illuminate\Support\Facades\Log;

class FriendlyError
{
    /**
     * Map any raw technical error into warm, jargon-free user copy.
     * Technical details are only kept in storage/logs, never displayed on screen.
     *
     * @return array{message: string, reason: ?string, retryable: bool}
     */
    public static function forSource(?string $rawError, ?string $sourceType = null, ?string $sourceLabel = null): array
    {
        if ($rawError === null || trim($rawError) === '') {
            return [
                'message' => '',
                'reason' => null,
                'retryable' => false,
            ];
        }

        $lower = strtolower($rawError);

        // Search not configured -> treated as quietly skipped
        if (str_contains($lower, 'search_provider')
            || str_contains($lower, 'search_api_key')
            || str_contains($lower, 'web search provider is not configured')
            || str_contains($lower, 'web search is not configured')
        ) {
            return [
                'message' => 'We skipped the online search this time. Adding your website or Google Maps link helps us find more.',
                'reason' => null,
                'retryable' => false,
            ];
        }

        // Daily limit exhausted
        if (str_contains($lower, 'daily') || str_contains($lower, 'per day') || str_contains($lower, 'requestsperday')) {
            return [
                'message' => "We're a little busy right now. Please try again in a minute. Everything you've added is safe.",
                'reason' => 'High demand today — please try again shortly.',
                'retryable' => true,
            ];
        }

        // Busy / rate limits / server overload / timeouts / search failures
        if (str_contains($lower, '429')
            || str_contains($lower, '503')
            || str_contains($lower, 'rate limit')
            || str_contains($lower, 'quota')
            || str_contains($lower, 'overloaded')
            || str_contains($lower, 'busy')
            || str_contains($lower, 'timed out')
            || str_contains($lower, 'timeout')
            || str_contains($lower, 'curl error')
            || str_contains($lower, 'serper')
            || str_contains($lower, 'tavily')
        ) {
            return [
                'message' => "We're a little busy right now. Please try again in a minute. Everything you've added is safe.",
                'reason' => null,
                'retryable' => true,
            ];
        }

        // Blocked social page
        if ($sourceType === 'social'
            || str_contains($lower, 'instagram')
            || str_contains($lower, 'blocks automated reading')
            || str_contains($lower, 'access this social page')
            || str_contains($lower, 'log in to continue')
        ) {
            return [
                'message' => "Instagram doesn't let us read this page. Paste your bio below and we'll use that instead.",
                'reason' => null,
                'retryable' => false,
            ];
        }

        // Unreadable PDF / image
        if (in_array($sourceType, ['pdf', 'image'], true)
            || str_contains($lower, 'blurry')
            || str_contains($lower, 'unreadable')
            || str_contains($lower, 'empty')
            || str_contains($lower, 'corrupt')
            || str_contains($lower, 'blank')
            || str_contains($lower, 'unsupported file format')
            || str_contains($lower, 'could not be found on disk')
        ) {
            return [
                'message' => "We couldn't read this file clearly. Try a sharper photo or type the details below.",
                'reason' => null,
                'retryable' => false,
            ];
        }

        Log::warning('Unmapped source error shown as friendly generic message', [
            'source_type' => $sourceType,
            'source_label' => $sourceLabel,
            'raw_error' => $rawError,
        ]);

        return [
            'message' => 'Something went wrong on our side. Please try again.',
            'reason' => null,
            'retryable' => true,
        ];
    }

    public static function forGeneration(?string $rawError): ?string
    {
        if ($rawError === null || trim($rawError) === '') {
            return null;
        }

        return self::forSource($rawError, 'generation')['message'];
    }
}
