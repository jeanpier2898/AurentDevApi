<?php

namespace App\Services\Billing;

use App\Models\Company;
use App\Models\Customer;
use App\Models\DocumentSeries;
use App\Models\ElectronicDocument;
use App\Models\IdempotencyRecord;
use App\Models\Integration;
use App\Models\Product;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class IssueInvoice
{
    public function __construct(
        private readonly ReserveDocumentNumber $reserveDocumentNumber,
    ) {}

    /**
     * Creates an immutable commercial snapshot. SUNAT/XML processing is a later stage.
     *
     * Product unit prices are treated as IGV-inclusive for taxable products.
     *
     * @return array{document: ElectronicDocument, reused: bool}
     */
    public function handle(Integration $integration, array $data, string $idempotencyKey): array
    {
        $requestHash = $this->requestHash($data);

        return DB::transaction(function () use ($integration, $data, $idempotencyKey, $requestHash): array {
            // Serialize invoice creation per integration so concurrent requests cannot
            // both pass the idempotency lookup before the unique key is inserted.
            Integration::query()->whereKey($integration->id)->lockForUpdate()->firstOrFail();

            abort_unless(
                $integration->companies()
                    ->where('companies.id', $data['company_id'])
                    ->where('companies.tenant_id', $integration->tenant_id)
                    ->where('companies.status', 'active')
                    ->wherePivot('status', 'active')
                    ->exists(),
                403,
            );

            $existing = IdempotencyRecord::query()
                ->where('integration_id', $integration->id)
                ->where('idempotency_key', $idempotencyKey)
                ->lockForUpdate()
                ->first();

            if ($existing) {
                if (! hash_equals($existing->request_hash, $requestHash)) {
                    throw new HttpResponseException(response()->json([
                        'message' => 'La clave de idempotencia ya fue utilizada con un contenido diferente.',
                        'code' => 'IDEMPOTENCY_KEY_REUSED',
                    ], JsonResponse::HTTP_CONFLICT));
                }

                if ($existing->document) {
                    return ['document' => $existing->document->load('items'), 'reused' => true];
                }

                throw new HttpResponseException(response()->json([
                    'message' => 'La solicitud con esta clave de idempotencia sigue en procesamiento.',
                    'code' => 'IDEMPOTENCY_IN_PROGRESS',
                ], JsonResponse::HTTP_CONFLICT));
            }

            $company = Company::query()
                ->whereKey($data['company_id'])
                ->where('tenant_id', $integration->tenant_id)
                ->where('status', 'active')
                ->firstOrFail();

            $customer = Customer::query()
                ->whereKey($data['customer_id'])
                ->where('company_id', $company->id)
                ->where('is_active', true)
                ->firstOrFail();

            $series = DocumentSeries::query()
                ->where('company_id', $company->id)
                ->where('document_type', '01')
                ->where('series', $data['series'])
                ->where('is_active', true)
                ->first();

            if (! $series) {
                throw ValidationException::withMessages([
                    'series' => ['La serie de factura no existe, está inactiva o no pertenece a la empresa.'],
                ]);
            }

            $idempotency = IdempotencyRecord::query()->create([
                'integration_id' => $integration->id,
                'idempotency_key' => $idempotencyKey,
                'request_hash' => $requestHash,
                'status' => 'processing',
            ]);

            $number = $this->reserveDocumentNumber->handle($company->id, '01', $series->series);
            $igvRate = (float) config('billing.igv_rate', 18);

            $customerSnapshot = [
                'id' => $customer->id,
                'document_type' => $customer->document_type,
                'document_number' => $customer->document_number,
                'name' => $customer->name,
                'address' => $customer->address,
                'email' => $customer->email,
                'phone' => $customer->phone,
                'country_code' => $customer->country_code,
                'ubigeo' => $customer->ubigeo,
            ];

            $document = ElectronicDocument::query()->create([
                'tenant_id' => $integration->tenant_id,
                'company_id' => $company->id,
                'integration_id' => $integration->id,
                'document_type' => '01',
                'series' => $series->series,
                'number' => $number,
                'issue_date' => $data['issue_date'],
                'currency' => $data['currency'],
                'customer_snapshot' => $customerSnapshot,
                'subtotal' => 0,
                'discount_total' => 0,
                'taxable_total' => 0,
                'exempt_total' => 0,
                'unaffected_total' => 0,
                'igv' => 0,
                'total' => 0,
                'internal_status' => 'draft',
                'sunat_status' => null,
            ]);

            $subtotal = 0.0;
            $discountTotal = 0.0;
            $taxableTotal = 0.0;
            $exemptTotal = 0.0;
            $unaffectedTotal = 0.0;
            $igvTotal = 0.0;

            foreach ($data['items'] as $index => $item) {
                $product = Product::query()
                    ->whereKey($item['product_id'])
                    ->where('company_id', $company->id)
                    ->where('is_active', true)
                    ->first();

                if (! $product) {
                    throw ValidationException::withMessages([
                        "items.{$index}.product_id" => ['El producto no existe, está inactivo o no pertenece a la empresa.'],
                    ]);
                }

                if ($product->currency !== $data['currency']) {
                    throw ValidationException::withMessages([
                        "items.{$index}.product_id" => ['La moneda del producto no coincide con la moneda del comprobante.'],
                    ]);
                }

                if (! in_array($product->igv_affectation, ['10', '20', '30'], true)) {
                    throw ValidationException::withMessages([
                        "items.{$index}.product_id" => ['La afectación IGV del producto aún no está soportada por este motor inicial.'],
                    ]);
                }

                $quantity = (float) $item['quantity'];
                $unitPrice = (float) $product->unit_price;
                $discountPercent = (float) ($item['discount_percent'] ?? 0);
                $grossAmount = round($quantity * $unitPrice, 2);
                $discountAmount = round($grossAmount * ($discountPercent / 100), 2);
                $netAmount = round($grossAmount - $discountAmount, 2);

                if ($product->igv_affectation === '10') {
                    $lineSubtotal = round($netAmount / (1 + ($igvRate / 100)), 2);
                    $lineIgv = round($netAmount - $lineSubtotal, 2);
                    $taxableTotal += $lineSubtotal;
                    $igvTotal += $lineIgv;
                    $taxRate = $igvRate;
                } elseif ($product->igv_affectation === '20') {
                    $lineSubtotal = $netAmount;
                    $lineIgv = 0.0;
                    $exemptTotal += $lineSubtotal;
                    $taxRate = 0.0;
                } else {
                    $lineSubtotal = $netAmount;
                    $lineIgv = 0.0;
                    $unaffectedTotal += $lineSubtotal;
                    $taxRate = 0.0;
                }

                $subtotal += $lineSubtotal;
                $discountTotal += $discountAmount;

                $document->items()->create([
                    'product_id' => $product->id,
                    'product_sku' => $product->sku,
                    'description' => $product->name,
                    'unit_code' => $product->unit_code,
                    'quantity' => $quantity,
                    'unit_price' => $unitPrice,
                    'discount_percent' => $discountPercent,
                    'discount_amount' => $discountAmount,
                    'line_subtotal' => $lineSubtotal,
                    'igv_amount' => $lineIgv,
                    'line_total' => $netAmount,
                    'igv_affectation' => $product->igv_affectation,
                    'tax_rate' => $taxRate,
                ]);
            }

            $subtotal = round($subtotal, 2);
            $discountTotal = round($discountTotal, 2);
            $taxableTotal = round($taxableTotal, 2);
            $exemptTotal = round($exemptTotal, 2);
            $unaffectedTotal = round($unaffectedTotal, 2);
            $igvTotal = round($igvTotal, 2);
            $total = round($subtotal + $igvTotal, 2);

            $document->update([
                'subtotal' => $subtotal,
                'discount_total' => $discountTotal,
                'taxable_total' => $taxableTotal,
                'exempt_total' => $exemptTotal,
                'unaffected_total' => $unaffectedTotal,
                'igv' => $igvTotal,
                'total' => $total,
            ]);

            $idempotency->update([
                'electronic_document_id' => $document->id,
                'status' => 'completed',
            ]);

            return ['document' => $document->load('items'), 'reused' => false];
        }, 3);
    }

    private function requestHash(array $data): string
    {
        $normalized = $this->sortKeysRecursively($data);

        return hash('sha256', json_encode($normalized, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    }

    private function sortKeysRecursively(array $value): array
    {
        foreach ($value as $key => $item) {
            if (is_array($item)) {
                $value[$key] = $this->sortKeysRecursively($item);
            }
        }

        if (! array_is_list($value)) {
            ksort($value);
        }

        return $value;
    }
}
