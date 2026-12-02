<?php

namespace App\Http\Controllers;

use App\Models\Company;
use App\Models\Integration;
use Illuminate\Http\Request;

abstract class IntegrationResourceController extends Controller
{
    protected function resolveCompany(Request $request, int $companyId): Company
    {
        $integration = $request->attributes->get('integration');

        abort_unless($integration instanceof Integration, 401);

        return $integration->companies()
            ->where('companies.id', $companyId)
            ->where('companies.tenant_id', $integration->tenant_id)
            ->where('companies.status', 'active')
            ->wherePivot('status', 'active')
            ->firstOrFail();
    }
}
