<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class DocumentSeries extends Model
{
    protected $fillable = ['company_id', 'document_type', 'series', 'next_number', 'is_active'];

    protected function casts(): array
    {
        return ['next_number' => 'integer', 'is_active' => 'boolean'];
    }
}
