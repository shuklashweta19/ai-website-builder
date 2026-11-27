<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Section extends Model
{
    use HasFactory;

    protected $fillable = [
        'site_id',
        'type',
        'position',
        'visible',
        'content_json',
    ];

    protected function casts(): array
    {
        return [
            'position' => 'integer',
            'visible' => 'boolean',
            'content_json' => 'array',
        ];
    }

    public function site(): BelongsTo
    {
        return $this->belongsTo(Site::class);
    }
}
