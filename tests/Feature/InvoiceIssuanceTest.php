<?php

use App\Models\ApiKey;
use App\Models\Company;
use App\Models\Customer;
use App\Models\DocumentSeries;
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
        ->assertAccepted()
        ->assertJsonPath('data.number', 1)
        ->assertJsonPath('data.totals.subtotal', '180.00')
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
        ->assertAccepted();

    $this->withToken($fixture['key'])
        ->withHeader('Idempotency-Key', 'invoice-repeat-0001')
        ->postJson('/api/v1/invoices', $payload)
        ->assertAccepted()
        ->assertJsonPath('data.id', $first->json('data.id'))
        ->assertJsonPath('meta.reused', true);

    expect(\App\Models\ElectronicDocument::query()->count())->toBe(1)
        ->and($fixture['company']->documentSeries()->first()->fresh()->next_number)->toBe(2);
});

it('rejects a changed payload for an existing idempotency key', function () {
    $fixture = makeInvoiceFixture();
    $payload = makeInvoicePayload($fixture);

    $this->withToken($fixture['key'])
        ->withHeader('Idempotency-Key', 'invoice-conflict-0001')
        ->postJson('/api/v1/invoices', $payload)
        ->assertAccepted();

    $payload['items'][0]['quantity'] = 3;

    $this->withToken($fixture['key'])
        ->withHeader('Idempotency-Key', 'invoice-conflict-0001')
        ->postJson('/api/v1/invoices', $payload)
        ->assertStatus(409)
        ->assertJsonPath('code', 'IDEMPOTENCY_KEY_REUSED');
});
