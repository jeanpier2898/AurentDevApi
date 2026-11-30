<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ElectronicDocument extends Model
{
    protected $fillable = ['tenant_id', 'company_id', 'integration_id', 'document_type', 'series', 'number', 'issue_date', 'currency', 'customer_snapshot', 'subtotal', 'igv', 'total', 'internal_status', 'sunat_status'];

    protected function casts(): array
    {
        return [
            'issue_date' => 'date',
            'customer_snapshot' => 'array',
            'subtotal' => 'decimal:2',
            'igv' => 'decimal:2',
            'total' => 'decimal:2',
        ];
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
