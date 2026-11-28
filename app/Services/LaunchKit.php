<?php

namespace App\Services;

use App\Models\Fact;
use App\Models\Project;
use App\Models\Site;
use Illuminate\Support\Str;
use SimpleSoftwareIO\QrCode\Facades\QrCode;

class LaunchKit
{
    public function publicUrl(Site $site): string
    {
        $baseUrl = rtrim((string) config('app.url', 'http://localhost'), '/');

        return "{$baseUrl}/s/{$site->slug}";
    }

    public function generateUniqueSlug(string $businessName, ?int $ignoreSiteId = null): string
    {
        $base = Str::slug($businessName) ?: 'business';
        $slug = $base;
        $counter = 2;

        while (
            Site::query()
                ->where('slug', $slug)
                ->when($ignoreSiteId !== null, fn ($q) => $q->where('id', '!=', $ignoreSiteId))
                ->exists()
        ) {
            $slug = "{$base}-{$counter}";
            $counter++;
        }

        return $slug;
    }

    public function qrSvg(string $publicUrl, int $size = 220): string
    {
        return (string) QrCode::format('svg')
            ->size($size)
            ->margin(1)
            ->color(15, 118, 110)
            ->backgroundColor(255, 255, 255)
            ->generate($publicUrl);
    }

    /**
     * Build a ready-to-share WhatsApp message strictly from confirmed facts and the live URL.
     */
    public function whatsAppMessage(Project $project, Site $site, string $publicUrl): string
    {
        $facts = $project->facts()
            ->usable()
            ->get()
            ->groupBy('field');

        $firstValue = function (string $field) use ($facts): ?string {
            /** @var Fact|null $fact */
            $fact = $facts->get($field)?->first();

            return $fact?->value;
        };

        $name = $firstValue('business_name') ?? $project->business_name;
        $tagline = $firstValue('tagline');
        $address = $firstValue('address');
        $hours = $firstValue('hours');
        $phone = $firstValue('phone');

        $lines = [
            "Hello! Visit *{$name}* online:",
            $publicUrl,
        ];

        if ($tagline) {
            $lines[] = $tagline;
        }
        if ($hours) {
            $lines[] = "Hours: {$hours}";
        }
        if ($address) {
            $lines[] = "Location: {$address}";
        }
        if ($phone) {
            $lines[] = "Call: {$phone}";
        }

        return implode("\n", $lines);
    }

    public function whatsAppShareUrl(string $message): string
    {
        return 'https://wa.me/?text='.rawurlencode($message);
    }

    /**
     * Collect confirmed poster metadata (never inventing missing fields).
     *
     * @return array<string, ?string>
     */
    public function posterDetails(Project $project, Site $site): array
    {
        $facts = $project->facts()
            ->usable()
            ->get()
            ->groupBy('field');

        $firstValue = function (string $field) use ($facts): ?string {
            /** @var Fact|null $fact */
            $fact = $facts->get($field)?->first();

            return $fact?->value;
        };

        $heroSection = $site->sections->firstWhere('type', 'hero');
        $tagline = $heroSection?->content_json['tagline'] ?? $firstValue('tagline');

        return [
            'business_name' => $firstValue('business_name') ?? $project->business_name,
            'city' => $firstValue('city') ?? $project->city,
            'tagline' => $tagline,
            'phone' => $firstValue('phone'),
            'address' => $firstValue('address'),
            'hours' => $firstValue('hours'),
        ];
    }
}
