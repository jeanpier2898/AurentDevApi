<?php

use App\Models\ApiKey;
use App\Models\Company;
use App\Models\Integration;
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
        'plain_key' => $plainKey,
    ];
}

function validInvoicePayload(int $companyId): array
{
    return [
        'company_id' => $companyId,
        'issue_date' => '2026-12-01',
        'currency' => 'PEN',
        'customer' => [
            'document_type' => '6',
            'document_number' => '20601234567',
            'name' => 'Cliente de prueba SAC',
        ],
        'items' => [
            [
                'description' => 'Servicio de prueba',
                'quantity' => 1,
                'unit_price' => 100,
                'igv_affectation' => '10',
            ],
        ],
    ];
}

it('allows an integration to use an active company assigned to it', function () {
    $fixture = invoiceApiFixture();

    $this->withToken($fixture['plain_key'])
        ->postJson('/api/v1/invoices', validInvoicePayload($fixture['company']->id))
        ->assertStatus(501)
        ->assertJsonPath('status', 'not_implemented');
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

    $this->withToken($fixture['plain_key'])
        ->postJson('/api/v1/invoices', validInvoicePayload($otherCompany->id))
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

    $this->withToken($fixture['plain_key'])
        ->postJson('/api/v1/invoices', validInvoicePayload($inactiveCompany->id))
        ->assertForbidden();
});

it('rejects a company that is itself inactive', function () {
    $fixture = invoiceApiFixture();

    $fixture['company']->update(['status' => 'inactive']);

    $this->withToken($fixture['plain_key'])
        ->postJson('/api/v1/invoices', validInvoicePayload($fixture['company']->id))
        ->assertForbidden();
});


it('rejects an integration when its tenant is inactive', function () {
    $fixture = invoiceApiFixture();

    $fixture['tenant']->update(['status' => 'suspended']);

    $this->withToken($fixture['plain_key'])
        ->postJson('/api/v1/invoices', validInvoicePayload($fixture['company']->id))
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
