<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MenuItem extends Model
{
    use HasFactory;

    protected $fillable = [
        'project_id',
        'source_id',
        'name',
        'price',
        'description',
        'confidence',
        'confirmed',
    ];

    protected function casts(): array
    {
        return [
            'confidence' => 'float',
            'confirmed' => 'boolean',
        ];
    }

    public function scopeConfirmed($query)
    {
        return $query->where('confirmed', true);
    }

    public function hasRealPrice(): bool
    {
        $raw = trim((string) $this->price);
        if ($raw === '' || in_array(strtolower($raw), ['null', 'n/a', 'na', '-', 'none'], true)) {
            return false;
        }

        return preg_match('/\d/', $raw) === 1;
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function source(): BelongsTo
    {
        return $this->belongsTo(Source::class);
    }
}
