<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Product extends Model
{
    use HasFactory;
    protected $fillable = [
        'company_id',
        'sku',
        'name',
        'description',
        'unit_code',
        'unit_price',
        'currency',
        'igv_affectation',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'unit_price' => 'decimal:6',
            'is_active' => 'boolean',
        ];
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }
}
