<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class FactAudit extends Model
{
    protected $table = 'fact_audit';

    public $timestamps = false;

    protected $fillable = [
        'fact_id',
        'site_id',
        'section_id',
        'action',
        'old_value',
        'new_value',
        'by',
        'created_at',
    ];

    protected function casts(): array
    {
        return [
            'created_at' => 'datetime',
        ];
    }

    public function fact(): BelongsTo
    {
        return $this->belongsTo(Fact::class);
    }

    public function site(): BelongsTo
    {
        return $this->belongsTo(Site::class);
    }

    public function section(): BelongsTo
    {
        return $this->belongsTo(Section::class);
    }
}
