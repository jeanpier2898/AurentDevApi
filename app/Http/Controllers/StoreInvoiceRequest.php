<?php

namespace App\Http\Controllers;

use Illuminate\Foundation\Http\FormRequest;

class StoreInvoiceRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->attributes->has('integration');
    }

    public function rules(): array
    {
        return [
            'company_id' => ['required', 'integer', 'min:1'],
            'issue_date' => ['required', 'date_format:Y-m-d'],
            'currency' => ['required', 'in:PEN,USD'],
            'customer.document_type' => ['required', 'in:1,4,6,7,0'],
            'customer.document_number' => ['required', 'string', 'max:20'],
            'customer.name' => ['required', 'string', 'max:200'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.description' => ['required', 'string', 'max:500'],
            'items.*.quantity' => ['required', 'numeric', 'gt:0'],
            'items.*.unit_price' => ['required', 'numeric', 'gte:0'],
            'items.*.igv_affectation' => ['required', 'string', 'max:2'],
        ];
    }
}
