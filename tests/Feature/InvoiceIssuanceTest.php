<?php

use App\Models\ApiKey;
use App\Models\Company;
use App\Models\Customer;
use App\Models\DocumentSeries;
use App\Models\ElectronicDocument;
use App\Models\Integration;
use App\Models\Product;
use App\Models\Tenant;
use Illuminate\Support\Facades\Hash;

function makeInvoiceFixture(): array
{
    $tenant = Tenant::query()->create(['name' => 'Invoice tenant', 'slug' => 'invoice-'.fake()->unique()->numerify('#####'), 'status' => 'active']);
    $integration = Integration::query()->create(['tenant_id' => $tenant->id, 'name' => 'ERP', 'status' => 'active']);
    $company = Company::query()->create(['tenant_id' => $tenant->id, 'ruc' => fake()->unique()->numerify('20#########'), 'legal_name' => 'Invoice SAC', 'status' => 'active']);
    $integration->companies()->attach($company->id, ['status' => 'active']);
    $key = 'aurent_invoice_test_123456789';
    ApiKey::query()->create(['integration_id' => $integration->id, 'name' => 'Test', 'key_prefix' => substr($key, 0, 12), 'key_hash' => Hash::make($key)]);
    $customer = Customer::query()->create(['company_id' => $company->id, 'document_type' => '6', 'document_number' => fake()->unique()->numerify('20#########'), 'name' => 'Cliente de prueba', 'is_active' => true]);
    $product = Product::query()->create(['company_id' => $company->id, 'sku' => 'SKU-001', 'name' => 'Servicio', 'unit_code' => 'NIU', 'unit_price' => 118, 'currency' => 'PEN', 'igv_affectation' => '10', 'is_active' => true]);
    DocumentSeries::query()->create(['company_id' => $company->id, 'document_type' => '01', 'series' => 'F001', 'next_number' => 1, 'is_active' => true]);

    return compact('tenant', 'integration', 'company', 'customer', 'product', 'key');
}

function makeInvoicePayload(array $fixture): array
{
    return [
        'company_id' => $fixture['company']->id,
        'series' => 'F001',
        'issue_date' => now()->toDateString(),
        'currency' => 'PEN',
        'customer_id' => $fixture['customer']->id,
        'items' => [['product_id' => $fixture['product']->id, 'quantity' => 2, 'discount_percent' => 10]],
    ];
}

it('creates an invoice and calculates amounts from catalog prices', function () {
    $fixture = makeInvoiceFixture();

    $this->withToken($fixture['key'])
        ->withHeader('Idempotency-Key', 'invoice-create-0001')
        ->postJson('/api/v1/invoices', makeInvoicePayload($fixture))
        ->assertCreated()
        ->assertJsonPath('data.number', 1)
        ->assertJsonPath('data.totals.subtotal', '180.00')
        ->assertJsonPath('data.totals.discount', '23.60')
        ->assertJsonPath('data.totals.igv', '32.40')
        ->assertJsonPath('data.totals.total', '212.40')
        ->assertJsonPath('meta.sunat_submission', 'not_started');
});

it('returns the same invoice for a repeated idempotency key', function () {
    $fixture = makeInvoiceFixture();
    $payload = makeInvoicePayload($fixture);

    $first = $this->withToken($fixture['key'])
        ->withHeader('Idempotency-Key', 'invoice-repeat-0001')
        ->postJson('/api/v1/invoices', $payload)
        ->assertCreated();

    $this->withToken($fixture['key'])
        ->withHeader('Idempotency-Key', 'invoice-repeat-0001')
        ->postJson('/api/v1/invoices', $payload)
        ->assertCreated()
        ->assertJsonPath('data.id', $first->json('data.id'))
        ->assertJsonPath('meta.reused', true);

    expect(ElectronicDocument::query()->count())->toBe(1)
        ->and($fixture['company']->documentSeries()->first()->fresh()->next_number)->toBe(2);
});

it('rejects a changed payload for an existing idempotency key', function () {
    $fixture = makeInvoiceFixture();
    $payload = makeInvoicePayload($fixture);

    $this->withToken($fixture['key'])
        ->withHeader('Idempotency-Key', 'invoice-conflict-0001')
        ->postJson('/api/v1/invoices', $payload)
        ->assertCreated();

    $payload['items'][0]['quantity'] = 3;

    $this->withToken($fixture['key'])
        ->withHeader('Idempotency-Key', 'invoice-conflict-0001')
        ->postJson('/api/v1/invoices', $payload)
        ->assertStatus(409)
        ->assertJsonPath('code', 'IDEMPOTENCY_KEY_REUSED');
});


it('keeps customer and product values as immutable invoice snapshots', function () {
    $fixture = makeInvoiceFixture();

    $response = $this->withToken($fixture['key'])
        ->withHeader('Idempotency-Key', 'invoice-snapshot-0001')
        ->postJson('/api/v1/invoices', makeInvoicePayload($fixture))
        ->assertCreated();

    $fixture['customer']->update(['name' => 'Nombre actualizado']);
    $fixture['product']->update(['name' => 'Servicio actualizado', 'unit_price' => 999]);

    $document = ElectronicDocument::query()
        ->with('items')
        ->findOrFail($response->json('data.id'));

    expect($document->customer_snapshot['name'])->toBe('Cliente de prueba')
        ->and($document->items->first()->description)->toBe('Servicio')
        ->and($document->items->first()->unit_price)->toBe('118.000000');
});

it('rejects products belonging to a different company', function () {
    $fixture = makeInvoiceFixture();

    $otherCompany = Company::query()->create([
        'tenant_id' => $fixture['tenant']->id,
        'ruc' => fake()->unique()->numerify('20#########'),
        'legal_name' => 'Other company',
        'status' => 'active',
    ]);

    $otherProduct = Product::query()->create([
        'company_id' => $otherCompany->id,
        'sku' => 'OTHER-001',
        'name' => 'Restricted product',
        'unit_code' => 'NIU',
        'unit_price' => 118,
        'currency' => 'PEN',
        'igv_affectation' => '10',
        'is_active' => true,
    ]);

    $payload = makeInvoicePayload($fixture);
    $payload['items'][0]['product_id'] = $otherProduct->id;

    $this->withToken($fixture['key'])
        ->withHeader('Idempotency-Key', 'invoice-company-isolation-0001')
        ->postJson('/api/v1/invoices', $payload)
        ->assertUnprocessable()
        ->assertJsonValidationErrors('items.0.product_id');

    expect(ElectronicDocument::query()->count())->toBe(0)
        ->and($fixture['company']->documentSeries()->first()->fresh()->next_number)->toBe(1);
});


it('splits taxable, exempt and unaffected bases into their own totals', function () {
    $fixture = makeInvoiceFixture();

    $exempt = Product::query()->create([
        'company_id' => $fixture['company']->id, 'sku' => 'SKU-EXEMPT',
        'name' => 'Producto exonerado', 'unit_code' => 'NIU', 'unit_price' => 50,
        'currency' => 'PEN', 'igv_affectation' => '20', 'is_active' => true,
    ]);
    $unaffected = Product::query()->create([
        'company_id' => $fixture['company']->id, 'sku' => 'SKU-UNAFFECTED',
        'name' => 'Producto inafecto', 'unit_code' => 'NIU', 'unit_price' => 20,
        'currency' => 'PEN', 'igv_affectation' => '30', 'is_active' => true,
    ]);

    $payload = makeInvoicePayload($fixture);
    $payload['items'] = [
        ['product_id' => $fixture['product']->id, 'quantity' => 1],
        ['product_id' => $exempt->id, 'quantity' => 1],
        ['product_id' => $unaffected->id, 'quantity' => 1],
    ];

    $this->withToken($fixture['key'])
        ->withHeader('Idempotency-Key', 'invoice-tax-categories-0001')
        ->postJson('/api/v1/invoices', $payload)
        ->assertCreated()
        ->assertJsonPath('data.totals.taxable', '100.00')
        ->assertJsonPath('data.totals.exempt', '50.00')
        ->assertJsonPath('data.totals.unaffected', '20.00')
        ->assertJsonPath('data.totals.subtotal', '170.00')
        ->assertJsonPath('data.totals.igv', '18.00')
        ->assertJsonPath('data.totals.total', '188.00');
});

it('rounds each line to cents and avoids float aggregation drift', function () {
    $fixture = makeInvoiceFixture();
    $fixture['product']->update(['unit_price' => '0.333333']);

    $payload = makeInvoicePayload($fixture);
    $payload['items'] = [[
        'product_id' => $fixture['product']->id,
        'quantity' => '3.0000',
        'discount_percent' => '12.50',
    ]];

    $this->withToken($fixture['key'])
        ->withHeader('Idempotency-Key', 'invoice-decimal-rounding-0001')
        ->postJson('/api/v1/invoices', $payload)
        ->assertCreated()
        ->assertJsonPath('data.totals.subtotal', '0.74')
        ->assertJsonPath('data.totals.discount', '0.13')
        ->assertJsonPath('data.totals.igv', '0.13')
        ->assertJsonPath('data.totals.total', '0.87');
});


it('rejects line amounts that exceed the document decimal capacity without consuming a number', function () {
    $fixture = makeInvoiceFixture();
    $fixture['product']->update(['unit_price' => '99999999.999999']);

    $payload = makeInvoicePayload($fixture);
    $payload['items'] = [[
        'product_id' => $fixture['product']->id,
        'quantity' => '999999999',
    ]];

    $this->withToken($fixture['key'])
        ->withHeader('Idempotency-Key', 'invoice-overflow-0001')
        ->postJson('/api/v1/invoices', $payload)
        ->assertUnprocessable()
        ->assertJsonValidationErrors('items.0.quantity');

    expect(ElectronicDocument::query()->count())->toBe(0)
        ->and($fixture['company']->documentSeries()->first()->fresh()->next_number)->toBe(1);
});


it('generates a UBL 2.1 XML invoice from the immutable commercial snapshot', function () {
    $fixture = makeInvoiceFixture();

    $created = $this->withToken($fixture['key'])
        ->withHeader('Idempotency-Key', 'invoice-ubl-xml-0001')
        ->postJson('/api/v1/invoices', makeInvoicePayload($fixture))
        ->assertCreated();

    $xmlResponse = $this->withToken($fixture['key'])
        ->get('/api/v1/invoices/'.$created->json('data.id').'/xml');

    $xmlResponse->assertOk()
        ->assertHeader('Content-Type', 'application/xml; charset=UTF-8');

    $xml = new DOMDocument();
    expect($xml->loadXML($xmlResponse->getContent()))->toBeTrue();

    $xpath = new DOMXPath($xml);
    $xpath->registerNamespace('ubl', 'urn:oasis:names:specification:ubl:schema:xsd:Invoice-2');
    $xpath->registerNamespace('cbc', 'urn:oasis:names:specification:ubl:schema:xsd:CommonBasicComponents-2');
    $xpath->registerNamespace('cac', 'urn:oasis:names:specification:ubl:schema:xsd:CommonAggregateComponents-2');

    expect($xpath->evaluate('string(/ubl:Invoice/cbc:UBLVersionID)'))->toBe('2.1')
        ->and($xpath->evaluate('string(/ubl:Invoice/cbc:InvoiceTypeCode)'))->toBe('01')
        ->and($xpath->evaluate('string(/ubl:Invoice/cbc:ID)'))->toBe('F001-00000001')
        ->and($xpath->evaluate('string(/ubl:Invoice/cac:AccountingSupplierParty/cac:Party/cac:PartyTaxScheme/cbc:CompanyID)'))->toBe($fixture['company']->ruc)
        ->and($xpath->evaluate('string(/ubl:Invoice/cac:AccountingCustomerParty/cac:Party/cac:PartyTaxScheme/cbc:CompanyID)'))->toBe($fixture['customer']->document_number)
        ->and($xpath->evaluate('string(/ubl:Invoice/cac:InvoiceLine/cac:Price/cbc:PriceAmount)'))->toBe('100.0000000000')
        ->and($xpath->evaluate('string(/ubl:Invoice/cac:InvoiceLine/cac:PricingReference/cac:AlternativeConditionPrice/cbc:PriceAmount)'))->toBe('106.2000000000')
        ->and($xpath->evaluate('string(/ubl:Invoice/cac:InvoiceLine/cac:AllowanceCharge/cbc:Amount)'))->toBe('20.00')
        ->and($xpath->evaluate('string(/ubl:Invoice/cac:InvoiceLine/cac:AllowanceCharge/cbc:BaseAmount)'))->toBe('200.00')
        ->and($xpath->evaluate('string(/ubl:Invoice/cac:LegalMonetaryTotal/cbc:AllowanceTotalAmount)'))->toBe('20.00')
        ->and($xpath->evaluate('string(/ubl:Invoice/cac:LegalMonetaryTotal/cbc:PayableAmount)'))->toBe('212.40')
        ->and($xpath->evaluate('count(/ubl:Invoice/cac:InvoiceLine)'))->toBe(1.0);
});

it('does not expose invoice XML to a different integration', function () {
    $fixture = makeInvoiceFixture();

    $created = $this->withToken($fixture['key'])
        ->withHeader('Idempotency-Key', 'invoice-ubl-isolation-0001')
        ->postJson('/api/v1/invoices', makeInvoicePayload($fixture))
        ->assertCreated();

    $otherIntegration = Integration::query()->create([
        'tenant_id' => $fixture['tenant']->id,
        'name' => 'Another ERP',
        'status' => 'active',
    ]);
    $otherIntegration->companies()->attach($fixture['company']->id, ['status' => 'active']);

    $otherKey = 'aurent_other_invoice_key_123456';
    ApiKey::query()->create([
        'integration_id' => $otherIntegration->id,
        'name' => 'Other integration',
        'key_prefix' => substr($otherKey, 0, 12),
        'key_hash' => Hash::make($otherKey),
    ]);

    $this->withToken($otherKey)
        ->get('/api/v1/invoices/'.$created->json('data.id').'/xml')
        ->assertNotFound();
});


it('reports that the official SUNAT schema bundle is not configured', function () {
    $fixture = makeInvoiceFixture();

    $created = $this->withToken($fixture['key'])
        ->withHeader('Idempotency-Key', 'invoice-ubl-schema-missing-0001')
        ->postJson('/api/v1/invoices', makeInvoicePayload($fixture))
        ->assertCreated();

    config(['billing.sunat.invoice_xsd' => base_path('resources/sunat/xsd/missing/UBL-Invoice-2.1.xsd')]);

    $this->withToken($fixture['key'])
        ->getJson('/api/v1/invoices/'.$created->json('data.id').'/xml/validation')
        ->assertStatus(503)
        ->assertJsonPath('code', 'UBL_SCHEMA_NOT_CONFIGURED');
});

it('does not expose XML validation to a different integration', function () {
    $fixture = makeInvoiceFixture();

    $created = $this->withToken($fixture['key'])
        ->withHeader('Idempotency-Key', 'invoice-ubl-validation-isolation-0001')
        ->postJson('/api/v1/invoices', makeInvoicePayload($fixture))
        ->assertCreated();

    $otherIntegration = Integration::query()->create([
        'tenant_id' => $fixture['tenant']->id,
        'name' => 'Validation outsider',
        'status' => 'active',
    ]);
    $otherIntegration->companies()->attach($fixture['company']->id, ['status' => 'active']);

    $otherKey = 'aurent_other_validation_key_123456';
    ApiKey::query()->create([
        'integration_id' => $otherIntegration->id,
        'name' => 'Other integration',
        'key_prefix' => substr($otherKey, 0, 12),
        'key_hash' => Hash::make($otherKey),
    ]);

    $this->withToken($otherKey)
        ->getJson('/api/v1/invoices/'.$created->json('data.id').'/xml/validation')
        ->assertNotFound();
});


it('maps taxable, exempt and unaffected item tax categories to SUNAT UBL codes', function () {
    $fixture = makeInvoiceFixture();

    $exempt = Product::query()->create([
        'company_id' => $fixture['company']->id,
        'sku' => 'UBL-EXEMPT',
        'name' => 'Servicio exonerado',
        'unit_code' => 'ZZ',
        'unit_price' => 50,
        'currency' => 'PEN',
        'igv_affectation' => '20',
        'is_active' => true,
    ]);
    $unaffected = Product::query()->create([
        'company_id' => $fixture['company']->id,
        'sku' => 'UBL-UNAFFECTED',
        'name' => 'Servicio inafecto',
        'unit_code' => 'ZZ',
        'unit_price' => 20,
        'currency' => 'PEN',
        'igv_affectation' => '30',
        'is_active' => true,
    ]);

    $payload = makeInvoicePayload($fixture);
    $payload['items'] = [
        ['product_id' => $fixture['product']->id, 'quantity' => 1],
        ['product_id' => $exempt->id, 'quantity' => 1],
        ['product_id' => $unaffected->id, 'quantity' => 1],
    ];

    $created = $this->withToken($fixture['key'])
        ->withHeader('Idempotency-Key', 'invoice-ubl-tax-categories-0001')
        ->postJson('/api/v1/invoices', $payload)
        ->assertCreated();

    $xmlResponse = $this->withToken($fixture['key'])
        ->get('/api/v1/invoices/'.$created->json('data.id').'/xml')
        ->assertOk();

    $xml = new DOMDocument();
    expect($xml->loadXML($xmlResponse->getContent()))->toBeTrue();

    $xpath = new DOMXPath($xml);
    $xpath->registerNamespace('ubl', 'urn:oasis:names:specification:ubl:schema:xsd:Invoice-2');
    $xpath->registerNamespace('cbc', 'urn:oasis:names:specification:ubl:schema:xsd:CommonBasicComponents-2');
    $xpath->registerNamespace('cac', 'urn:oasis:names:specification:ubl:schema:xsd:CommonAggregateComponents-2');

    expect($xpath->evaluate('string(/ubl:Invoice/cac:InvoiceLine[1]/cac:TaxTotal/cac:TaxSubtotal/cac:TaxCategory/cbc:ID)'))->toBe('S')
        ->and($xpath->evaluate('string(/ubl:Invoice/cac:InvoiceLine[2]/cac:TaxTotal/cac:TaxSubtotal/cac:TaxCategory/cbc:ID)'))->toBe('E')
        ->and($xpath->evaluate('string(/ubl:Invoice/cac:InvoiceLine[3]/cac:TaxTotal/cac:TaxSubtotal/cac:TaxCategory/cbc:ID)'))->toBe('O')
        ->and($xpath->evaluate('string(/ubl:Invoice/cac:InvoiceLine[1]/cac:TaxTotal/cac:TaxSubtotal/cac:TaxCategory/cac:TaxScheme/cbc:ID)'))->toBe('1000')
        ->and($xpath->evaluate('string(/ubl:Invoice/cac:InvoiceLine[2]/cac:TaxTotal/cac:TaxSubtotal/cac:TaxCategory/cac:TaxScheme/cbc:ID)'))->toBe('9997')
        ->and($xpath->evaluate('string(/ubl:Invoice/cac:InvoiceLine[3]/cac:TaxTotal/cac:TaxSubtotal/cac:TaxCategory/cac:TaxScheme/cbc:ID)'))->toBe('9998')
        ->and($xpath->evaluate('string(/ubl:Invoice/cac:InvoiceLine[2]/cac:TaxTotal/cac:TaxSubtotal/cac:TaxCategory/cbc:Percent)'))->toBe('18.00')
        ->and($xpath->evaluate('string(/ubl:Invoice/cac:InvoiceLine[3]/cac:TaxTotal/cac:TaxSubtotal/cac:TaxCategory/cbc:TaxExemptionReasonCode)'))->toBe('30');
});
