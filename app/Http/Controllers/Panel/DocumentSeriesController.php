<?php

namespace App\Http\Controllers\Panel;

use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Models\Tenant;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class DocumentSeriesController extends Controller
{
    public function index(Request $request, int $tenant, int $company): JsonResponse
    {
        $companyRecord = $this->findCompany($request, $company);

        return response()->json([
            'data' => $companyRecord->documentSeries()->orderBy('document_type')->orderBy('series')->get(),
        ]);
    }

    public function store(Request $request, int $tenant, int $company): JsonResponse
    {
        $companyRecord = $this->findCompany($request, $company);
        $data = $request->validate([
            'document_type' => [
                'required',
                'string',
                'size:2',
                Rule::exists('tax_catalog_items', 'code')->where(
                    fn ($query) => $query->where('tax_catalog_id', function ($subquery): void {
                        $subquery->select('id')->from('tax_catalogs')->where('code', '01');
                    })->where('is_active', true),
                ),
            ],
            'series' => ['required', 'string', 'size:4', 'regex:/^[A-Z0-9]{4}$/'],
            'next_number' => ['sometimes', 'integer', 'min:1'],
        ]);

        $series = $companyRecord->documentSeries()->create($data + ['is_active' => true]);

        return response()->json(['data' => $series], 201);
    }

    public function update(Request $request, int $tenant, int $company, int $series): JsonResponse
    {
        $companyRecord = $this->findCompany($request, $company);
        $seriesRecord = $companyRecord->documentSeries()->whereKey($series)->firstOrFail();
        $data = $request->validate([
            'is_active' => ['required', 'boolean'],
        ]);

        $seriesRecord->update($data);

        return response()->json(['data' => $seriesRecord->fresh()]);
    }

    public function destroy(Request $request, int $tenant, int $company, int $series): JsonResponse
    {
        $companyRecord = $this->findCompany($request, $company);
        $seriesRecord = $companyRecord->documentSeries()->whereKey($series)->firstOrFail();
        $seriesRecord->update(['is_active' => false]);

        return response()->json([], 204);
    }

    private function findCompany(Request $request, int $company): Company
    {
        $tenantRecord = Tenant::query()
            ->whereKey($request->route('tenant'))
            ->where('status', 'active')
            ->firstOrFail();

        return $tenantRecord->companies()
            ->whereKey($company)
            ->where('status', 'active')
            ->firstOrFail();
    }
}
