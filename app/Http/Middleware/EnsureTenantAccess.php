<?php

namespace App\Http\Middleware;

use App\Models\Tenant;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureTenantAccess
{
    public function handle(Request $request, Closure $next): Response
    {
        $tenantId = $request->route('tenant');
        $tenantId = $tenantId instanceof Tenant ? $tenantId->getKey() : (int) $tenantId;
        $tenant = Tenant::query()->findOrFail($tenantId);
        $user = $request->user();

        abort_unless(
            $user !== null && ($user->isPlatformAdmin() || ($tenant->status === 'active' && $user->tenants()->whereKey($tenant->id)->exists())),
            404,
        );

        $request->attributes->set('current_tenant', $tenant);

        return $next($request);
    }
}
