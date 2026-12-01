<?php

namespace App\\Http\\Controllers;

use App\\Models\\ElectronicDocument;
use App\\Models\\Integration;
use App\\Services\\Billing\\Ubl\\InvoiceUbl21Builder;
use Illuminate\\Http\\Request;
use Symfony\\Component\\HttpFoundation\\Response;

class InvoiceXmlController extends Controller
{
    public function show(Request $request, int $document, InvoiceUbl21Builder $builder): Response
    {
        $integration = $request->attributes->get('integration');

        abort_unless($integration instanceof Integration, 401);

        $electronicDocument = ElectronicDocument::query()
            ->whereKey($document)
            ->where('tenant_id', $integration->tenant_id)
            ->where('integration_id', $integration->id)
            ->whereHas('company', function ($query) use ($integration): void {
                $query->where('tenant_id', $integration->tenant_id)
                    ->where('status', 'active')
                    ->whereHas('integrations', function ($integrations) use ($integration): void {
                        $integrations->where('integrations.id', $integration->id)
                            ->where('integration_companies.status', 'active');
                    });
            })
            ->firstOrFail();

        return response($builder->build($electronicDocument), 200, [
            'Content-Type' => 'application/xml; charset=UTF-8',
            'Content-Disposition' => 'inline; filename="'.$electronicDocument->series.'-'.$electronicDocument->number.'.xml"',
            'Cache-Control' => 'private, no-store',
        ]);
    }
}
