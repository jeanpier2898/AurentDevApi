<?php

namespace App\Http\Controllers;

use App\Models\Customer;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class CustomerController extends IntegrationResourceController
{
    public function index(Request $request): JsonResponse
    {
        $company = $this->resolveCompany($request, $request->integer('company_id'));

        $paginator = $company->customers()
            ->when(! $request->boolean('include_inactive'), fn ($query) => $query->where('is_active', true))
            ->orderBy('name')
            ->paginate(25);

        return response()->json([
            'data' => $paginator->items(),
            'meta' => [
                'current_page' => $paginator->currentPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
                'last_page' => $paginator->lastPage(),
            ],
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $company = $this->resolveCompany($request, $request->integer('company_id'));
        $data = $request->validate([
            'document_type' => ['required', 'string', 'max:2'],
            'document_number' => [
                'required',
                'string',
                'max:20',
                Rule::unique('customers')->where(fn ($query) => $query
                    ->where('company_id', $company->id)
                    ->where('document_type', $request->input('document_type'))),
            ],
            'name' => ['required', 'string', 'max:200'],
            'email' => ['nullable', 'email', 'max:255'],
            'address' => ['nullable', 'string', 'max:255'],
            'phone' => ['nullable', 'string', 'max:30'],
            'country_code' => ['sometimes', 'string', 'size:2'],
            'ubigeo' => ['nullable', 'string', 'size:6'],
        ]);

        $data['country_code'] ??= 'PE';

        $customer = $company->customers()->create($data);

        return response()->json(['data' => $customer], 201);
    }

    public function show(Request $request, int $customer): JsonResponse
    {
        $company = $this->resolveCompany($request, $request->integer('company_id'));
        $customerRecord = $company->customers()->whereKey($customer)->firstOrFail();

        return response()->json(['data' => $customerRecord]);
    }

    public function update(Request $request, int $customer): JsonResponse
    {
        $company = $this->resolveCompany($request, $request->integer('company_id'));
        $customerRecord = $company->customers()->whereKey($customer)->firstOrFail();
        $data = $request->validate([
            'document_type' => ['sometimes', 'required', 'string', 'max:2'],
            'document_number' => [
                'sometimes',
                'required',
                'string',
                'max:20',
                Rule::unique('customers')->where(fn ($query) => $query
                    ->where('company_id', $company->id)
                    ->where('document_type', $request->input('document_type', $customerRecord->document_type)))
                    ->ignore($customerRecord->id),
            ],
            'name' => ['sometimes', 'required', 'string', 'max:200'],
            'email' => ['nullable', 'email', 'max:255'],
            'address' => ['nullable', 'string', 'max:255'],
            'phone' => ['nullable', 'string', 'max:30'],
            'country_code' => ['sometimes', 'string', 'size:2'],
            'ubigeo' => ['nullable', 'string', 'size:6'],
            'is_active' => ['sometimes', 'boolean'],
        ]);

        $customerRecord->update($data);

        return response()->json(['data' => $customerRecord->fresh()]);
    }

    public function destroy(Request $request, int $customer): JsonResponse
    {
        $company = $this->resolveCompany($request, $request->integer('company_id'));
        $customerRecord = $company->customers()->whereKey($customer)->firstOrFail();
        $customerRecord->update(['is_active' => false]);

        return response()->json([], 204);
    }
}
