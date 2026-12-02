<?php

use App\Models\ApiKey;
use App\Models\Company;
use App\Models\Customer;
use App\Models\DocumentSeries;
use App\Models\Integration;
use App\Models\Product;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Support\Facades\Hash;

function invoiceApiFixture(): array
{
    $tenant = Tenant::query()->create([
        'name' => 'Tenant Alpha',
        'slug' => 'tenant-alpha',
        'status' => 'active',
    ]);

    $integration = Integration::query()->create([
        'tenant_id' => $tenant->id,
        'name' => 'ERP Alpha',
        'status' => 'active',
    ]);

    $company = Company::query()->create([
        'tenant_id' => $tenant->id,
        'ruc' => '20123456789',
        'legal_name' => 'Empresa Alpha SAC',
        'status' => 'active',
    ]);

    $integration->companies()->attach($company->id, ['status' => 'active']);

    $customer = Customer::query()->create([
        'company_id' => $company->id,
        'document_type' => '6',
        'document_number' => '20601234567',
        'name' => 'Cliente de prueba SAC',
        'is_active' => true,
    ]);

    $product = Product::query()->create([
        'company_id' => $company->id,
        'sku' => 'AUTH-TEST-001',
        'name' => 'Servicio de prueba',
        'unit_code' => 'NIU',
        'unit_price' => 118,
        'currency' => 'PEN',
        'igv_affectation' => '10',
        'is_active' => true,
    ]);

    DocumentSeries::query()->create([
        'company_id' => $company->id,
        'document_type' => '01',
        'series' => 'F001',
        'next_number' => 1,
        'is_active' => true,
    ]);

    $plainKey = 'aurent_test_key_12345678901234567890';

    ApiKey::query()->create([
        'integration_id' => $integration->id,
        'name' => 'Feature test key',
        'key_prefix' => substr($plainKey, 0, 12),
        'key_hash' => Hash::make($plainKey),
    ]);

    return [
        'tenant' => $tenant,
        'integration' => $integration,
        'company' => $company,
        'customer' => $customer,
        'product' => $product,
        'plain_key' => $plainKey,
    ];
}

function validInvoicePayload(array $fixture): array
{
    return [
        'company_id' => $fixture['company']->id,
        'series' => 'F001',
        'issue_date' => '2026-12-01',
        'currency' => 'PEN',
        'customer_id' => $fixture['customer']->id,
        'items' => [
            [
                'product_id' => $fixture['product']->id,
                'quantity' => 1,
            ],
        ],
    ];
}

it('allows an integration to use an active company assigned to it', function () {
    $fixture = invoiceApiFixture();

    $this->withToken($fixture['plain_key'])
        ->withHeader('Idempotency-Key', 'auth-invoice-0001')
        ->postJson('/api/v1/invoices', validInvoicePayload($fixture))
        ->assertCreated()
        ->assertJsonPath('data.status', 'draft')
        ->assertJsonPath('meta.sunat_submission', 'not_started');
});

it('rejects a company that belongs to another tenant', function () {
    $fixture = invoiceApiFixture();

    $otherTenant = Tenant::query()->create([
        'name' => 'Tenant Beta',
        'slug' => 'tenant-beta',
        'status' => 'active',
    ]);

    $otherCompany = Company::query()->create([
        'tenant_id' => $otherTenant->id,
        'ruc' => '20987654321',
        'legal_name' => 'Empresa Beta SAC',
        'status' => 'active',
    ]);

    $payload = validInvoicePayload($fixture);
    $payload['company_id'] = $otherCompany->id;

    $this->withToken($fixture['plain_key'])
        ->withHeader('Idempotency-Key', 'auth-invoice-0002')
        ->postJson('/api/v1/invoices', $payload)
        ->assertForbidden();
});

it('rejects a company whose integration assignment is inactive', function () {
    $fixture = invoiceApiFixture();

    $inactiveCompany = Company::query()->create([
        'tenant_id' => $fixture['tenant']->id,
        'ruc' => '20111222333',
        'legal_name' => 'Empresa Inactiva SAC',
        'status' => 'active',
    ]);

    $fixture['integration']->companies()->attach($inactiveCompany->id, ['status' => 'inactive']);

    $payload = validInvoicePayload($fixture);
    $payload['company_id'] = $inactiveCompany->id;

    $this->withToken($fixture['plain_key'])
        ->withHeader('Idempotency-Key', 'auth-invoice-0003')
        ->postJson('/api/v1/invoices', $payload)
        ->assertForbidden();
});

it('rejects a company that is itself inactive', function () {
    $fixture = invoiceApiFixture();

    $fixture['company']->update(['status' => 'inactive']);

    $this->withToken($fixture['plain_key'])
        ->withHeader('Idempotency-Key', 'auth-invoice-0004')
        ->postJson('/api/v1/invoices', validInvoicePayload($fixture))
        ->assertForbidden();
});

it('rejects an integration when its tenant is inactive', function () {
    $fixture = invoiceApiFixture();

    $fixture['tenant']->update(['status' => 'suspended']);

    $this->withToken($fixture['plain_key'])
        ->withHeader('Idempotency-Key', 'auth-invoice-0005')
        ->postJson('/api/v1/invoices', validInvoicePayload($fixture))
        ->assertForbidden();
});

it('recognizes tenant membership roles and the global platform administrator', function () {
    $fixture = invoiceApiFixture();

    $user = User::query()->create([
        'name' => 'Tenant Owner',
        'email' => 'owner@example.test',
        'password' => 'password',
    ]);

    $user->tenants()->attach($fixture['tenant']->id, ['role' => 'owner']);

    expect($user->hasTenantRole($fixture['tenant']->id, 'owner'))->toBeTrue()
        ->and($user->hasTenantRole($fixture['tenant']->id, ['admin', 'operator']))->toBeFalse()
        ->and($user->isPlatformAdmin())->toBeFalse();

    $platformAdmin = User::query()->create([
        'name' => 'Platform Admin',
        'email' => 'platform@example.test',
        'password' => 'password',
    ]);

    $platformAdmin->forceFill(['is_platform_admin' => true])->save();

    expect($platformAdmin->fresh()->isPlatformAdmin())->toBeTrue();
});
