<?php

namespace App\Http\Controllers;

use App\Models\Integration;
use App\Services\Billing\IssueInvoice;
use Illuminate\Http\JsonResponse;

class InvoiceController extends Controller
{
    public function store(StoreInvoiceRequest $request, IssueInvoice $issueInvoice): JsonResponse
    {
        $integration = $request->attributes->get('integration');

        abort_unless($integration instanceof Integration, 401);

        $result = $issueInvoice->handle(
            $integration,
            $request->safe()->except('idempotency_key'),
            $request->validated('idempotency_key'),
        );

        $document = $result['document'];

        return response()->json([
            'data' => [
                'id' => $document->id,
                'document_type' => $document->document_type,
                'series' => $document->series,
                'number' => $document->number,
                'issue_date' => $document->issue_date->toDateString(),
                'currency' => $document->currency,
                'customer' => $document->customer_snapshot,
                'totals' => [
                    'subtotal' => $document->subtotal,
                    'discount' => $document->discount_total,
                    'taxable' => $document->taxable_total,
                    'exempt' => $document->exempt_total,
                    'unaffected' => $document->unaffected_total,
                    'igv' => $document->igv,
                    'total' => $document->total,
                ],
                'status' => $document->internal_status,
                'items' => $document->items,
            ],
            'meta' => [
                'reused' => $result['reused'],
                'sunat_submission' => 'not_started',
            ],
        ], JsonResponse::HTTP_ACCEPTED);
    }
}
