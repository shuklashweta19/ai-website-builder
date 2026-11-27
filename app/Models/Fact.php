<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Fact extends Model
{
    use HasFactory;

    protected $fillable = [
        'project_id',
        'source_id',
        'field',
        'value',
        'normalized_value',
        'evidence',
        'metadata_json',
        'source_updated_at',
        'confidence',
        'status',
    ];

    protected function casts(): array
    {
        return [
            'confidence' => 'float',
            'metadata_json' => 'array',
            'source_updated_at' => 'datetime',
        ];
    }

    public function scopeUsable(Builder $query): Builder
    {
        return $query->whereIn('status', ['confirmed', 'user_provided']);
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function source(): BelongsTo
    {
        return $this->belongsTo(Source::class);
    }

    public function audits(): HasMany
    {
        return $this->hasMany(FactAudit::class);
    }
}
