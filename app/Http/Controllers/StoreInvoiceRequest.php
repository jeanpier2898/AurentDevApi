<?php

namespace App\Http\Controllers;

use App\Models\Integration;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreInvoiceRequest extends FormRequest
{
    public function authorize(): bool
    {
        $integration = $this->attributes->get('integration');

        if (! $integration instanceof Integration || ! $this->filled('company_id')) {
            return false;
        }

        return $integration->companies()
            ->where('companies.id', $this->integer('company_id'))
            ->where('companies.tenant_id', $integration->tenant_id)
            ->where('companies.status', 'active')
            ->wherePivot('status', 'active')
            ->exists();
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'idempotency_key' => $this->header('Idempotency-Key'),
        ]);
    }

    public function rules(): array
    {
        $companyId = $this->integer('company_id');

        return [
            'company_id' => ['required', 'integer', 'min:1'],
            'idempotency_key' => ['required', 'string', 'min:8', 'max:100'],
            'series' => [
                'required',
                'string',
                'size:4',
                'regex:/^F[A-Z0-9]{3}$/',
                Rule::exists('document_series', 'series')
                    ->where(fn ($query) => $query->where('company_id', $companyId)
                        ->where('document_type', '01')
                        ->where('is_active', true)),
            ],
            'issue_date' => ['required', 'date_format:Y-m-d'],
            'currency' => ['required', 'in:PEN,USD'],
            'customer_id' => [
                'required',
                'integer',
                Rule::exists('customers', 'id')->where(fn ($query) => $query
                    ->where('company_id', $companyId)
                    ->where('is_active', true)),
            ],
            'items' => ['required', 'array', 'min:1', 'max:100'],
            'items.*.product_id' => [
                'required',
                'integer',
                Rule::exists('products', 'id')->where(fn ($query) => $query
                    ->where('company_id', $companyId)
                    ->where('is_active', true)),
            ],
            'items.*.quantity' => ['required', 'numeric', 'decimal:0,4', 'gt:0', 'max:999999999'],
            'items.*.discount_percent' => ['sometimes', 'numeric', 'decimal:0,2', 'between:0,100'],
        ];
    }
}
