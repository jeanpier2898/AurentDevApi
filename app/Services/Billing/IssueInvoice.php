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
    private const MAX_DOCUMENT_TOTAL_CENTS = 99_999_999_999_999;

    public function __construct(
        private readonly ReserveDocumentNumber $reserveDocumentNumber,
    ) {}

    /**
     * Creates an immutable commercial snapshot. SUNAT/XML processing is a later stage.
     *
     * Product unit prices are treated as IGV-inclusive. Each line is rounded to cents.
     * discount_total stores the gross discount (including its tax portion) as an
     * informational amount; it is already reflected in net line totals.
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

            if (! is_finite($igvRate) || $igvRate <= 0 || $igvRate >= 100) {
                throw new \\LogicException('BILLING_IGV_RATE must be a finite percentage greater than 0 and lower than 100.');
            }

            $taxRateBasisPoints = (int) round($igvRate * 100, 0, PHP_ROUND_HALF_UP);
            $taxDenominator = 10_000 + $taxRateBasisPoints;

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

            $subtotalCents = 0;
            $discountTotalCents = 0;
            $taxableTotalCents = 0;
            $exemptTotalCents = 0;
            $unaffectedTotalCents = 0;
            $igvTotalCents = 0;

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
                // Round each line extension once, then aggregate all monetary values as integer cents.
                $grossAmount = $quantity * $unitPrice;

                if (! is_finite($grossAmount) || $grossAmount > (self::MAX_DOCUMENT_TOTAL_CENTS / 100)) {
                    throw ValidationException::withMessages([
                        "items.{$index}.quantity" => ['El importe de la línea supera el máximo admitido por el comprobante.'],
                    ]);
                }

                $grossCents = (int) round($grossAmount * 100, 0, PHP_ROUND_HALF_UP);
                $discountBasisPoints = (int) round($discountPercent * 100, 0, PHP_ROUND_HALF_UP);
                $discountCents = intdiv(($grossCents * $discountBasisPoints) + 5_000, 10_000);
                $netCents = $grossCents - $discountCents;

                if ($product->igv_affectation === '10') {
                    $lineSubtotalCents = intdiv(($netCents * 10_000) + intdiv($taxDenominator, 2), $taxDenominator);
                    $lineIgvCents = $netCents - $lineSubtotalCents;
                    $taxableTotalCents += $lineSubtotalCents;
                    $taxRate = $igvRate;
                } elseif ($product->igv_affectation === '20') {
                    $lineSubtotalCents = $netCents;
                    $lineIgvCents = 0;
                    $exemptTotalCents += $lineSubtotalCents;
                    $taxRate = 0.0;
                } else {
                    $lineSubtotalCents = $netCents;
                    $lineIgvCents = 0;
                    $unaffectedTotalCents += $lineSubtotalCents;
                    $taxRate = 0.0;
                }

                $subtotalCents += $lineSubtotalCents;
                $discountTotalCents += $discountCents;
                $igvTotalCents += $lineIgvCents;
                $lineTotalCents = $netCents;

                foreach ([$subtotalCents, $discountTotalCents, $taxableTotalCents, $exemptTotalCents, $unaffectedTotalCents, $igvTotalCents] as $amountCents) {
                    if ($amountCents > self::MAX_DOCUMENT_TOTAL_CENTS) {
                        throw ValidationException::withMessages([
                            'items' => ['El importe acumulado supera el máximo admitido por el comprobante.'],
                        ]);
                    }
                }

                $document->items()->create([
                    'product_id' => $product->id,
                    'product_sku' => $product->sku,
                    'description' => $product->name,
                    'unit_code' => $product->unit_code,
                    'quantity' => $quantity,
                    'unit_price' => $unitPrice,
                    'discount_percent' => $discountPercent,
                    'discount_amount' => $this->centsToDecimal($discountCents),
                    'line_subtotal' => $this->centsToDecimal($lineSubtotalCents),
                    'igv_amount' => $this->centsToDecimal($lineIgvCents),
                    'line_total' => $this->centsToDecimal($lineTotalCents),
                    'igv_affectation' => $product->igv_affectation,
                    'tax_rate' => $taxRate,
                ]);
            }

            $totalCents = $subtotalCents + $igvTotalCents;

            if ($totalCents > self::MAX_DOCUMENT_TOTAL_CENTS) {
                throw ValidationException::withMessages([
                    'items' => ['El total supera el máximo admitido por el comprobante.'],
                ]);
            }

            $document->update([
                'subtotal' => $this->centsToDecimal($subtotalCents),
                'discount_total' => $this->centsToDecimal($discountTotalCents),
                'taxable_total' => $this->centsToDecimal($taxableTotalCents),
                'exempt_total' => $this->centsToDecimal($exemptTotalCents),
                'unaffected_total' => $this->centsToDecimal($unaffectedTotalCents),
                'igv' => $this->centsToDecimal($igvTotalCents),
                'total' => $this->centsToDecimal($totalCents),
            ]);

            $idempotency->update([
                'electronic_document_id' => $document->id,
                'status' => 'completed',
            ]);

            return ['document' => $document->load('items'), 'reused' => false];
        }, 3);
    }

    private function centsToDecimal(int $cents): string
    {
        return intdiv($cents, 100).'.'.str_pad((string) ($cents % 100), 2, '0', STR_PAD_LEFT);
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
