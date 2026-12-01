<?php

namespace App\Http\Controllers\Panel;

use App\Http\Controllers\Controller;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class TenantMemberController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $tenant = $this->tenant($request);

        return response()->json([
            'data' => $tenant->users()->orderBy('name')->get(['users.id', 'users.name', 'users.email'])
                ->map(fn (User $user): array => [
                    'id' => $user->id,
                    'name' => $user->name,
                    'email' => $user->email,
                    'role' => $user->pivot->role,
                ]),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $tenant = $this->tenant($request);
        $data = $request->validate([
            'email' => ['required', 'email', 'exists:users,email'],
            'role' => ['required', Rule::in($request->user()->isPlatformAdmin() ? ['owner', 'admin', 'operator'] : ['admin', 'operator'])],
        ]);

        abort_if(
            ! $request->user()->isPlatformAdmin()
                && $request->user()->hasTenantRole($tenant->id, 'admin')
                && $data['role'] !== 'operator',
            403,
        );

        $user = User::query()->where('email', $data['email'])->firstOrFail();

        abort_if($tenant->users()->whereKey($user->id)->exists(), 409, 'El usuario ya pertenece a este tenant.');

        $tenant->users()->attach($user->id, ['role' => $data['role']]);

        return response()->json([
            'data' => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'role' => $data['role'],
            ],
        ], 201);
    }

    public function update(Request $request, int $user): JsonResponse
    {
        $tenant = $this->tenant($request);
        $data = $request->validate([
            'role' => ['required', Rule::in($request->user()->isPlatformAdmin() ? ['owner', 'admin', 'operator'] : ['admin', 'operator'])],
        ]);

        $member = $tenant->users()->whereKey($user)->firstOrFail();
        $this->ensureRoleCanBeManaged($request, $member);

        abort_if(
            $member->pivot->role === 'owner'
                && $data['role'] !== 'owner'
                && $tenant->users()->wherePivot('role', 'owner')->count() <= 1,
            409,
            'No se puede degradar al último propietario del tenant.',
        );

        $member->pivot->role = $data['role'];
        $member->pivot->save();

        return response()->json(['data' => [
            'id' => $member->id,
            'name' => $member->name,
            'email' => $member->email,
            'role' => $data['role'],
        ]]);
    }

    public function destroy(Request $request, int $user): JsonResponse
    {
        $tenant = $this->tenant($request);
        $member = $tenant->users()->whereKey($user)->firstOrFail();

        abort_if(
            $member->pivot->role === 'owner'
                && $tenant->users()->wherePivot('role', 'owner')->count() <= 1,
            409,
            'No se puede retirar al último propietario del tenant.',
        );

        $this->ensureRoleCanBeManaged($request, $member);

        $tenant->users()->detach($member->id);

        return response()->json([], 204);
    }

    private function tenant(Request $request): Tenant
    {
        return $request->attributes->get('current_tenant');
    }

    private function ensureRoleCanBeManaged(Request $request, User $member): void
    {
        if ($request->user()->isPlatformAdmin()) {
            return;
        }

        abort_if($member->pivot->role === 'owner', 403);
        abort_if(
            $request->user()->hasTenantRole($this->tenant($request)->id, 'admin')
                && $member->pivot->role !== 'operator',
            403,
        );
    }
}
