<?php

namespace App\Http\Controllers\Panel;

use App\Http\Controllers\Controller;
use App\Models\ApiKey;
use App\Models\Integration;
use App\Models\Tenant;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class ApiKeyController extends Controller
{
    public function index(Request $request, int $integration): JsonResponse
    {
        $record = $this->findIntegration($request, $integration);

        return response()->json([
            'data' => $record->apiKeys()->latest()->get([
                'id', 'integration_id', 'name', 'key_prefix', 'last_used_at', 'expires_at', 'revoked_at', 'created_at',
            ]),
        ]);
    }

    public function store(Request $request, int $integration): JsonResponse
    {
        $record = $this->findIntegration($request, $integration);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'expires_at' => ['nullable', 'date', 'after:now'],
        ]);

        $plainTextKey = 'aur_'.Str::random(64);
        $apiKey = $record->apiKeys()->create([
            'name' => $data['name'],
            'key_prefix' => substr($plainTextKey, 0, 12),
            'key_hash' => Hash::make($plainTextKey),
            'expires_at' => $data['expires_at'] ?? null,
        ]);

        return response()->json([
            'data' => [
                'id' => $apiKey->id,
                'integration_id' => $apiKey->integration_id,
                'name' => $apiKey->name,
                'key_prefix' => $apiKey->key_prefix,
                'key' => $plainTextKey,
                'expires_at' => $apiKey->expires_at,
                'created_at' => $apiKey->created_at,
            ],
            'warning' => 'Esta clave se muestra una sola vez. Guárdala en un lugar seguro.',
        ], 201);
    }

    public function destroy(Request $request, int $integration, int $apiKey): JsonResponse
    {
        $record = $this->findIntegration($request, $integration);
        $key = $record->apiKeys()->whereKey($apiKey)->firstOrFail();
        $key->update(['revoked_at' => now()]);

        return response()->json([], 204);
    }

    private function findIntegration(Request $request, int $integration): Integration
    {
        $tenant = $request->attributes->get('current_tenant');

        return $tenant->integrations()->whereKey($integration)->firstOrFail();
    }
}
