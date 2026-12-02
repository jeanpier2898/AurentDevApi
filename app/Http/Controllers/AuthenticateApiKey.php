<?php

namespace App\Http\Controllers;

use App\Models\ApiKey;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Symfony\Component\HttpFoundation\Response;

class AuthenticateApiKey
{
    public function handle(Request $request, Closure $next): Response
    {
        $plain = $request->bearerToken();

        if (! $plain || strlen($plain) < 16) {
            return response()->json(['message' => 'API key requerida.'], 401);
        }

        $prefix = substr($plain, 0, 12);
        $key = ApiKey::query()
            ->with('integration.tenant')
            ->where('key_prefix', $prefix)
            ->whereNull('revoked_at')
            ->first();

        if (! $key || ($key->expires_at && $key->expires_at->isPast()) || ! Hash::check($plain, $key->key_hash)) {
            return response()->json(['message' => 'API key invalida o expirada.'], 401);
        }

        if (! $key->integration || $key->integration->status !== 'active') {
            return response()->json(['message' => 'Integracion inactiva.'], 403);
        }

        if (! $key->integration->tenant || $key->integration->tenant->status !== 'active') {
            return response()->json(['message' => 'Tenant inactivo.'], 403);
        }

        $key->forceFill(['last_used_at' => now()])->save();
        $request->attributes->set('integration', $key->integration);
        $request->attributes->set('api_key', $key);

        return $next($request);
    }
}
