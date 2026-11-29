<?php

namespace App\Support;

class AppUrl
{
    /**
     * Normalize APP_URL so accidental quotes, whitespace, invisible characters, key prefixes,
     * or missing schemes never produce a malformed URI during Artisan or config loading.
     */
    public static function normalize(mixed $raw, string $fallback = 'http://localhost'): string
    {
        if (! is_string($raw)) {
            return $fallback;
        }

        $stripEdgeNoise = static fn (string $value): string => preg_replace(
            '/^[\s\p{C}\x{FEFF}\x{200B}-\x{200D}\x{2060}]+|[\s\p{C}\x{FEFF}\x{200B}-\x{200D}\x{2060}]+$/u',
            '',
            $value
        ) ?? trim($value);

        $cleaned = trim($stripEdgeNoise($raw), " \t\n\r\0\x0B\"'`");
        $cleaned = preg_replace('/^APP_URL\s*=\s*/i', '', $cleaned) ?? $cleaned;
        $cleaned = trim($stripEdgeNoise($cleaned), " \t\n\r\0\x0B\"'`");
        $cleaned = $stripEdgeNoise($cleaned);
        $cleaned = preg_replace('/^(https?)\s*:\s*\/\//i', '$1://', $cleaned) ?? $cleaned;

        if ($cleaned === '') {
            return $fallback;
        }

        if (str_starts_with($cleaned, '//')) {
            $cleaned = 'https:'.$cleaned;
        } elseif (! preg_match('#^[a-zA-Z][a-zA-Z0-9+.-]*://#', $cleaned)) {
            if (preg_match('/^(localhost|127\.0\.0\.1|0\.0\.0\.0)(:\d+)?(\/.*)?$/i', $cleaned)) {
                $cleaned = 'http://'.$cleaned;
            } elseif (! str_contains($cleaned, ':') || preg_match('/^[a-z0-9.-]+:\d+(\/.*)?$/i', $cleaned)) {
                $cleaned = 'https://'.$cleaned;
            }
        }

        $cleaned = rtrim($cleaned, '/');
        $parts = parse_url($cleaned);
        $scheme = strtolower((string) ($parts['scheme'] ?? ''));

        if (! in_array($scheme, ['http', 'https'], true) || empty($parts['host'])) {
            return $fallback;
        }

        if (filter_var($cleaned, FILTER_VALIDATE_URL) === false) {
            return $fallback;
        }

        return $cleaned;
    }
}
