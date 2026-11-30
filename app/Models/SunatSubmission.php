<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SunatSubmission extends Model
{
    protected $fillable = ['electronic_document_id', 'operation', 'ticket', 'request_payload_path', 'response_code', 'response_description', 'status', 'submitted_at', 'responded_at'];

    protected function casts(): array
    {
        return ['submitted_at' => 'datetime', 'responded_at' => 'datetime'];
    }

    public function document(): BelongsTo
    {
        return $this->belongsTo(ElectronicDocument::class, 'electronic_document_id');
    }
}
