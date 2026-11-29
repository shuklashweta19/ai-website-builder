<?php

namespace App\Services;

use App\Models\Project;
use Throwable;

class BusinessCategoryDetector
{
    /** @var array<string, list<string>> */
    private const KEYWORD_MAP = [
        'Cafe/Restaurant' => [
            'cafe', 'coffee', 'espresso', 'roaster', 'bakery', 'bistro', 'restaurant',
            'kitchen', 'diner', 'thali', 'biryani', 'pizza', 'burger', 'tea', 'sweets',
            'mithai', 'chaat', 'dining', 'catering', 'latte', 'paneer', 'masala', 'menu',
        ],
        'Salon/Spa' => [
            'salon', 'spa', 'massage', 'abhyanga', 'ayurvedic', 'ayurveda', 'facial',
            'haircut', 'manicure', 'pedicure', 'wellness', 'beauty', 'parlour', 'parlor',
            'grooming', 'barber', 'waxing', 'bridal',
        ],
        'Clinic' => [
            'clinic', 'dental', 'dentist', 'doctor', 'dr.', 'hospital', 'medical',
            'physio', 'physiotherapy', 'therapy', 'diagnostics', 'lab', 'health',
            'pharmacy', 'consultation', 'orthopedic', 'dermatology', 'pediatric',
        ],
        'Hardware/Industrial' => [
            'hardware', 'tools', 'industrial', 'steel', 'iron', 'pipes', 'plumbing',
            'electrical', 'paint', 'cement', 'timber', 'plywood', 'bolts', 'fasteners',
            'welding', 'machinery', 'manufacturing', 'engineering', 'traders', 'mill',
        ],
        'Jewellery/Premium' => [
            'jewel', 'jewellery', 'jewelry', 'gold', 'diamond', 'silver', 'bridal gold',
            'gem', 'boutique', 'luxury', 'watch', 'couture', 'bangles', 'necklace',
        ],
        'Gym/Studio' => [
            'gym', 'fitness', 'yoga', 'pilates', 'crossfit', 'workout', 'trainer',
            'zumba', 'dance studio', 'martial', 'karate', 'cardio', 'strength', 'weights',
        ],
        'Retail Shop' => [
            'shop', 'store', 'mart', 'bazaar', 'supermarket', 'garments', 'clothing',
            'apparel', 'shoes', 'electronics', 'gifts', 'books', 'stationery', 'florist',
            'flowers', 'pet', 'organic',
        ],
    ];

    public function __construct(private readonly ?GeminiClient $gemini = null) {}

    /**
     * Detect business category from confirmed/active facts and business name using PHP keywords first,
     * optionally falling back to Gemini strictly from confirmed text.
     */
    public function detect(Project $project, bool $allowAiFallback = false): string
    {
        $existingConfirmed = $project->facts()
            ->where('field', 'business_category')
            ->where('status', '!=', 'rejected')
            ->latest('id')
            ->value('value');

        $allowed = config('themes.categories', []);
        if (is_string($existingConfirmed) && in_array($existingConfirmed, $allowed, true)) {
            return $existingConfirmed;
        }

        $corpusParts = [$project->business_name];
        $facts = $project->facts()
            ->where('status', '!=', 'rejected')
            ->get(['field', 'value']);

        foreach ($facts as $fact) {
            if ($fact->field !== 'business_category') {
                $corpusParts[] = $fact->value;
            }
        }

        foreach ($project->menuItems()->get(['name', 'description']) as $item) {
            $corpusParts[] = $item->name;
            if ($item->description) {
                $corpusParts[] = $item->description;
            }
        }

        $corpus = ' '.strtolower(implode(' ', $corpusParts)).' ';

        $bestCategory = null;
        $bestScore = 0;

        foreach (self::KEYWORD_MAP as $category => $keywords) {
            $score = 0;
            foreach ($keywords as $keyword) {
                $needle = strtolower($keyword);
                if (str_contains($needle, ' ')) {
                    if (str_contains($corpus, $needle)) {
                        $score += 2;
                    }
                } elseif (preg_match('/\b'.preg_quote($needle, '/').'/i', $corpus) === 1) {
                    $score++;
                }
            }

            if ($score > $bestScore) {
                $bestScore = $score;
                $bestCategory = $category;
            }
        }

        if ($bestCategory !== null) {
            return $bestCategory;
        }

        if ($allowAiFallback && $this->gemini && $this->gemini->isConfigured() && $facts->isNotEmpty()) {
            try {
                $summaryText = $facts->take(12)->map(fn ($f) => "{$f->field}: {$f->value}")->implode("\n");
                $options = implode(', ', $allowed);
                $result = $this->gemini->json(
                    "Pick the single best category from [{$options}] based ONLY on these facts for {$project->business_name}:\n{$summaryText}\nReturn JSON: {\"category\": \"...\"}."
                );
                $suggested = trim((string) ($result['category'] ?? ''));
                if (in_array($suggested, $allowed, true)) {
                    return $suggested;
                }
            } catch (Throwable) {
                // Fall back silently to Other when AI lookup fails.
            }
        }

        return 'Other';
    }

    public function suggestPreset(Project $project): string
    {
        $category = $this->detect($project, false);
        $map = config('themes.category_presets', []);

        return (string) ($map[$category] ?? config('themes.default', 'fresh-minimal'));
    }

    public function presetForCategory(string $category): string
    {
        $map = config('themes.category_presets', []);

        return (string) ($map[$category] ?? config('themes.default', 'fresh-minimal'));
    }
}
