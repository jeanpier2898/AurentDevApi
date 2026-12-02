<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TaxCatalogItem extends Model
{
    protected $fillable = [
        'tax_catalog_id',
        'code',
        'description',
        'is_active',
        'valid_from',
        'valid_until',
        'metadata',
    ];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'valid_from' => 'date',
            'valid_until' => 'date',
            'metadata' => 'array',
        ];
    }

    public function catalog(): BelongsTo
    {
        return $this->belongsTo(TaxCatalog::class, 'tax_catalog_id');
    }
}
