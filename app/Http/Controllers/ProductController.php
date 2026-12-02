<?php

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class ProductController extends IntegrationResourceController
{
    public function index(Request $request): JsonResponse
    {
        $company = $this->resolveCompany($request, $request->integer('company_id'));

        $paginator = $company->products()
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
            'sku' => [
                'required',
                'string',
                'max:50',
                Rule::unique('products')->where(fn ($query) => $query->where('company_id', $company->id)),
            ],
            'name' => ['required', 'string', 'max:200'],
            'description' => ['nullable', 'string', 'max:500'],
            'unit_code' => ['required', 'string', 'size:3'],
            'unit_price' => ['required', 'numeric', 'decimal:0,6', 'min:0', 'max:99999999.999999'],
            'currency' => ['required', 'in:PEN,USD'],
            'igv_affectation' => ['required', 'string', 'size:2'],
        ]);

        $product = $company->products()->create($data);

        return response()->json(['data' => $product], 201);
    }

    public function show(Request $request, int $product): JsonResponse
    {
        $company = $this->resolveCompany($request, $request->integer('company_id'));
        $productRecord = $company->products()->whereKey($product)->firstOrFail();

        return response()->json(['data' => $productRecord]);
    }

    public function update(Request $request, int $product): JsonResponse
    {
        $company = $this->resolveCompany($request, $request->integer('company_id'));
        $productRecord = $company->products()->whereKey($product)->firstOrFail();
        $data = $request->validate([
            'sku' => [
                'sometimes',
                'required',
                'string',
                'max:50',
                Rule::unique('products')->where(fn ($query) => $query->where('company_id', $company->id))
                    ->ignore($productRecord->id),
            ],
            'name' => ['sometimes', 'required', 'string', 'max:200'],
            'description' => ['nullable', 'string', 'max:500'],
            'unit_code' => ['sometimes', 'required', 'string', 'size:3'],
            'unit_price' => ['sometimes', 'required', 'numeric', 'decimal:0,6', 'min:0', 'max:99999999.999999'],
            'currency' => ['sometimes', 'required', 'in:PEN,USD'],
            'igv_affectation' => ['sometimes', 'required', 'string', 'size:2'],
            'is_active' => ['sometimes', 'boolean'],
        ]);

        $productRecord->update($data);

        return response()->json(['data' => $productRecord->fresh()]);
    }

    public function destroy(Request $request, int $product): JsonResponse
    {
        $company = $this->resolveCompany($request, $request->integer('company_id'));
        $productRecord = $company->products()->whereKey($product)->firstOrFail();
        $productRecord->update(['is_active' => false]);

        return response()->json([], 204);
    }
}
