<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ElectronicDocument extends Model
{
    protected $fillable = [
        'tenant_id',
        'company_id',
        'integration_id',
        'document_type',
        'series',
        'number',
        'issue_date',
        'currency',
        'customer_snapshot',
        'subtotal',
        'discount_total',
        'taxable_total',
        'exempt_total',
        'unaffected_total',
        'igv',
        'total',
        'internal_status',
        'sunat_status',
    ];

    protected function casts(): array
    {
        return [
            'issue_date' => 'date',
            'customer_snapshot' => 'array',
            'subtotal' => 'decimal:2',
            'discount_total' => 'decimal:2',
            'taxable_total' => 'decimal:2',
            'exempt_total' => 'decimal:2',
            'unaffected_total' => 'decimal:2',
            'igv' => 'decimal:2',
            'total' => 'decimal:2',
        ];
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(DocumentItem::class);
    }

    public function submissions(): HasMany
    {
        return $this->hasMany(SunatSubmission::class);
    }
}
