<?php

namespace App\Http\Controllers\Panel;

use App\Http\Controllers\Controller;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class TenantController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $user = $request->user();
        $query = Tenant::query()->withCount(['companies', 'integrations', 'users']);

        if (! $user->isPlatformAdmin()) {
            $query->whereIn('id', $user->tenants()->select('tenants.id'));
        }

        return response()->json(['data' => $query->orderBy('name')->get()]);
    }

    public function store(Request $request): JsonResponse
    {
        abort_unless($request->user()->isPlatformAdmin(), 403);

        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'slug' => ['required', 'alpha_dash', 'max:255', 'unique:tenants,slug'],
            'owner_user_id' => ['required', 'integer', 'exists:users,id'],
        ]);

        $tenant = DB::transaction(function () use ($data): Tenant {
            $tenant = Tenant::query()->create([
                'name' => $data['name'],
                'slug' => $data['slug'],
                'status' => 'active',
            ]);

            $tenant->users()->attach($data['owner_user_id'], ['role' => 'owner']);

            return $tenant;
        });

        return response()->json(['data' => $tenant->load('users:id,name,email')], 201);
    }

    public function show(Request $request): JsonResponse
    {
        $tenant = $request->attributes->get('current_tenant');

        return response()->json([
            'data' => $tenant->loadCount(['companies', 'integrations', 'users']),
        ]);
    }

    public function update(Request $request): JsonResponse
    {
        abort_unless($request->user()->isPlatformAdmin(), 403);

        $tenant = $request->attributes->get('current_tenant');
        $data = $request->validate([
            'name' => ['sometimes', 'required', 'string', 'max:255'],
            'slug' => ['sometimes', 'required', 'alpha_dash', 'max:255', Rule::unique('tenants', 'slug')->ignore($tenant->id)],
            'status' => ['sometimes', 'required', Rule::in(['active', 'suspended'])],
        ]);

        $tenant->update($data);

        return response()->json(['data' => $tenant->fresh()]);
    }
}
