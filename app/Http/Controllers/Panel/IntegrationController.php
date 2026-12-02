<?php

namespace App\Http\Controllers\Panel;

use App\Http\Controllers\Controller;
use App\Models\Integration;
use App\Models\Tenant;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class IntegrationController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        return response()->json([
            'data' => $this->tenant($request)->integrations()->with('companies:id,ruc,legal_name')->orderBy('name')->get(),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:2000'],
        ]);

        $integration = $this->tenant($request)->integrations()->create($data + ['status' => 'active']);

        return response()->json(['data' => $integration], 201);
    }

    public function show(Request $request, int $integration): JsonResponse
    {
        return response()->json(['data' => $this->findIntegration($request, $integration)->load('companies:id,ruc,legal_name')]);
    }

    public function update(Request $request, int $integration): JsonResponse
    {
        $record = $this->findIntegration($request, $integration);
        $data = $request->validate([
            'name' => ['sometimes', 'required', 'string', 'max:255'],
            'description' => ['sometimes', 'nullable', 'string', 'max:2000'],
            'status' => ['sometimes', 'required', Rule::in(['active', 'inactive'])],
        ]);

        $record->update($data);

        return response()->json(['data' => $record->fresh()]);
    }

    public function syncCompanies(Request $request, int $integration): JsonResponse
    {
        $record = $this->findIntegration($request, $integration);
        $data = $request->validate([
            'company_ids' => ['present', 'array'],
            'company_ids.*' => ['required', 'integer', 'distinct'],
        ]);

        $companyIds = $this->tenant($request)->companies()
            ->where('status', 'active')
            ->whereIn('id', $data['company_ids'])
            ->pluck('id')
            ->all();

        abort_unless(count($companyIds) === count($data['company_ids']), 422, 'Una o más empresas no pertenecen a este tenant.');

        $record->companies()->sync(collect($companyIds)->mapWithKeys(
            fn ($companyId): array => [(int) $companyId => ['status' => 'active']],
        )->all());

        return response()->json(['data' => $record->load('companies:id,ruc,legal_name')]);
    }

    public function destroy(Request $request, int $integration): JsonResponse
    {
        $record = $this->findIntegration($request, $integration);
        $record->update(['status' => 'inactive']);

        return response()->json([], 204);
    }

    private function tenant(Request $request): Tenant
    {
        return $request->attributes->get('current_tenant');
    }

    private function findIntegration(Request $request, int $integration): Integration
    {
        return $this->tenant($request)->integrations()->whereKey($integration)->firstOrFail();
    }
}
