<?php

namespace App\\Http\\Controllers;

use App\\Models\\ElectronicDocument;
use App\\Models\\Integration;
use App\\Services\\Billing\\Ubl\\InvoiceUbl21Builder;
use App\\Services\\Billing\\Ubl\\UblSchemaNotConfigured;
use App\\Services\\Billing\\Ubl\\UblXsdValidator;
use Illuminate\\Http\\JsonResponse;
use Illuminate\\Http\\Request;
use Symfony\\Component\\HttpFoundation\\Response;

class InvoiceXmlController extends Controller
{
    public function show(Request $request, int $document, InvoiceUbl21Builder $builder): Response
    {
        $electronicDocument = $this->findAuthorizedDocument($request, $document);

        return response($builder->build($electronicDocument), 200, [
            'Content-Type' => 'application/xml; charset=UTF-8',
            'Content-Disposition' => 'inline; filename="'.$electronicDocument->series.'-'.$electronicDocument->number.'.xml"',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    public function validate(
        Request $request,
        int $document,
        InvoiceUbl21Builder $builder,
        UblXsdValidator $validator
    ): JsonResponse {
        $electronicDocument = $this->findAuthorizedDocument($request, $document);
        $xml = $builder->build($electronicDocument);

        try {
            $result = $validator->validate($xml);
        } catch (UblSchemaNotConfigured) {
            return response()->json([
                'code' => 'UBL_SCHEMA_NOT_CONFIGURED',
                'message' => 'El paquete XSD oficial de SUNAT UBL 2.1 no está instalado o configurado en el servidor.',
            ], 503);
        }

        return response()->json([
            'data' => [
                'valid' => $result['valid'],
                'validation_scope' => 'ubl_2_1_xsd',
                'sunat_business_rules' => 'not_implemented',
                'errors' => $result['errors'],
            ],
        ], $result['valid'] ? 200 : 422);
    }

    private function findAuthorizedDocument(Request $request, int $document): ElectronicDocument
    {
        $integration = $request->attributes->get('integration');

        abort_unless($integration instanceof Integration, 401);

        return ElectronicDocument::query()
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
    }
}
