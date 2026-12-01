<?php

namespace App\Services\Billing;

use App\Models\DocumentSeries;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ReserveDocumentNumber
{
    public function handle(int $companyId, string $documentType, string $series): int
    {
        return DB::transaction(function () use ($companyId, $documentType, $series): int {
            $documentSeries = DocumentSeries::query()
                ->where('company_id', $companyId)
                ->where('document_type', $documentType)
                ->where('series', $series)
                ->where('is_active', true)
                ->lockForUpdate()
                ->first();

            if (! $documentSeries) {
                throw ValidationException::withMessages([
                    'series' => ['La serie no existe, está inactiva o no pertenece a la empresa.'],
                ]);
            }

            $number = $documentSeries->next_number;

            $documentSeries->increment('next_number');

            return $number;
        }, 3);
    }
}
