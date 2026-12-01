<?php

namespace App\Http\Controllers\Panel;

use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Models\Tenant;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class CompanyController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        return response()->json(['data' => $this->tenant($request)->companies()->orderBy('legal_name')->get()]);
    }

    public function store(Request $request): JsonResponse
    {
        $tenant = $this->tenant($request);
        $data = $request->validate([
            'ruc' => ['required', 'digits:11', Rule::unique('companies', 'ruc')->where('tenant_id', $tenant->id)],
            'legal_name' => ['required', 'string', 'max:255'],
            'trade_name' => ['nullable', 'string', 'max:255'],
            'address' => ['nullable', 'string', 'max:255'],
            'ubigeo' => ['nullable', 'digits:6'],
        ]);

        $company = $tenant->companies()->create($data + ['status' => 'active']);

        return response()->json(['data' => $company], 201);
    }

    public function show(Request $request, int $company): JsonResponse
    {
        return response()->json(['data' => $this->findCompany($request, $company)->load('integrations:id,name,status')]);
    }

    public function update(Request $request, int $company): JsonResponse
    {
        $tenant = $this->tenant($request);
        $record = $this->findCompany($request, $company);
        $data = $request->validate([
            'ruc' => ['sometimes', 'required', 'digits:11', Rule::unique('companies', 'ruc')->where('tenant_id', $tenant->id)->ignore($record->id)],
            'legal_name' => ['sometimes', 'required', 'string', 'max:255'],
            'trade_name' => ['sometimes', 'nullable', 'string', 'max:255'],
            'address' => ['sometimes', 'nullable', 'string', 'max:255'],
            'ubigeo' => ['sometimes', 'nullable', 'digits:6'],
            'status' => ['sometimes', 'required', Rule::in(['active', 'inactive'])],
        ]);

        $record->update($data);

        return response()->json(['data' => $record->fresh()]);
    }

    public function destroy(Request $request, int $company): JsonResponse
    {
        $record = $this->findCompany($request, $company);
        $record->update(['status' => 'inactive']);

        return response()->json([], 204);
    }

    private function tenant(Request $request): Tenant
    {
        return $request->attributes->get('current_tenant');
    }

    private function findCompany(Request $request, int $company): Company
    {
        return $this->tenant($request)->companies()->whereKey($company)->firstOrFail();
    }
}
