<?php

namespace App\Http\Middleware;

use App\Models\Tenant;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureTenantRole
{
    public function handle(Request $request, Closure $next, string ...$roles): Response
    {
        $tenant = $request->attributes->get('current_tenant');
        $user = $request->user();

        abort_unless($tenant instanceof Tenant && $user !== null, 404);

        abort_unless(
            $user->isPlatformAdmin() || $user->hasTenantRole($tenant->id, $roles),
            403,
        );

        return $next($request);
    }
}
