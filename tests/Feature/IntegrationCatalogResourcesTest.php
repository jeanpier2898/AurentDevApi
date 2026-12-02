<?php

use App\Models\ApiKey;
use App\Models\Company;
use App\Models\Integration;
use App\Models\Tenant;
use Illuminate\Support\Facades\Hash;

function catalogResourceFixture(): array
{
    $tenant = Tenant::query()->create([
        'name' => 'Catalog Tenant',
        'slug' => 'catalog-'.fake()->unique()->numerify('#####'),
        'status' => 'active',
    ]);

    $integration = Integration::query()->create([
        'tenant_id' => $tenant->id,
        'name' => 'Catalog ERP',
        'status' => 'active',
    ]);

    $company = Company::query()->create([
        'tenant_id' => $tenant->id,
        'ruc' => fake()->unique()->numerify('20#########'),
        'legal_name' => 'Catalog Company SAC',
        'status' => 'active',
    ]);

    $integration->companies()->attach($company->id, ['status' => 'active']);

    $plainKey = 'aurent_catalog_test_1234567890';

    ApiKey::query()->create([
        'integration_id' => $integration->id,
        'name' => 'Catalog feature key',
        'key_prefix' => substr($plainKey, 0, 12),
        'key_hash' => Hash::make($plainKey),
    ]);

    return compact('tenant', 'integration', 'company', 'plainKey');
}

it('creates and lists customers within the authorized company', function () {
    $fixture = catalogResourceFixture();

    $this->withToken($fixture['plainKey'])
        ->postJson('/api/v1/customers', [
            'company_id' => $fixture['company']->id,
            'document_type' => '6',
            'document_number' => '20601234567',
            'name' => 'Cliente de prueba SAC',
            'email' => 'ventas@example.test',
            'phone' => '+51987654321',
        ])
        ->assertCreated()
        ->assertJsonPath('data.name', 'Cliente de prueba SAC')
        ->assertJsonPath('data.country_code', 'PE');

    $this->withToken($fixture['plainKey'])
        ->getJson('/api/v1/customers?company_id='.$fixture['company']->id)
        ->assertOk()
        ->assertJsonPath('data.0.name', 'Cliente de prueba SAC');
});

it('does not expose customers belonging to another company', function () {
    $fixture = catalogResourceFixture();
    $otherCompany = Company::query()->create([
        'tenant_id' => $fixture['tenant']->id,
        'ruc' => '20999888777',
        'legal_name' => 'Other Company SAC',
        'status' => 'active',
    ]);
    $customer = $otherCompany->customers()->create([
        'document_type' => '6',
        'document_number' => '20123456789',
        'name' => 'Private customer',
    ]);

    $this->withToken($fixture['plainKey'])
        ->getJson('/api/v1/customers/'.$customer->id.'?company_id='.$fixture['company']->id)
        ->assertNotFound();
});

it('creates and updates products within the authorized company', function () {
    $fixture = catalogResourceFixture();

    $this->withToken($fixture['plainKey'])
        ->postJson('/api/v1/products', [
            'company_id' => $fixture['company']->id,
            'sku' => 'SRV-001',
            'name' => 'Servicio de soporte',
            'description' => 'Soporte técnico mensual',
            'unit_code' => 'NIU',
            'unit_price' => 150.50,
            'currency' => 'PEN',
            'igv_affectation' => '10',
        ])
        ->assertCreated()
        ->assertJsonPath('data.sku', 'SRV-001')
        ->assertJsonPath('data.currency', 'PEN');

    $productId = \App\Models\Product::query()->where('company_id', $fixture['company']->id)->value('id');

    $this->withToken($fixture['plainKey'])
        ->patchJson('/api/v1/products/'.$productId.'?company_id='.$fixture['company']->id, [
            'unit_price' => 175.25,
        ])
        ->assertOk()
        ->assertJsonPath('data.unit_price', '175.250000');
});

it('does not expose products from companies not assigned to the integration', function () {
    $fixture = catalogResourceFixture();
    $otherCompany = Company::query()->create([
        'tenant_id' => $fixture['tenant']->id,
        'ruc' => '20888777666',
        'legal_name' => 'Unassigned Company SAC',
        'status' => 'active',
    ]);
    $product = $otherCompany->products()->create([
        'sku' => 'OTHER-001',
        'name' => 'Restricted product',
        'unit_code' => 'NIU',
        'unit_price' => 10,
        'currency' => 'PEN',
        'igv_affectation' => '10',
    ]);

    $this->withToken($fixture['plainKey'])
        ->getJson('/api/v1/products/'.$product->id.'?company_id='.$fixture['company']->id)
        ->assertNotFound();
});

it('rejects duplicate customer identity documents and product SKUs per company', function () {
    $fixture = catalogResourceFixture();

    $customerPayload = [
        'company_id' => $fixture['company']->id,
        'document_type' => '6',
        'document_number' => '20111111111',
        'name' => 'First customer',
    ];

    $this->withToken($fixture['plainKey'])->postJson('/api/v1/customers', $customerPayload)->assertCreated();
    $this->withToken($fixture['plainKey'])->postJson('/api/v1/customers', $customerPayload)->assertUnprocessable();

    $productPayload = [
        'company_id' => $fixture['company']->id,
        'sku' => 'DUP-001',
        'name' => 'First product',
        'unit_code' => 'NIU',
        'unit_price' => 10,
        'currency' => 'PEN',
        'igv_affectation' => '10',
    ];

    $this->withToken($fixture['plainKey'])->postJson('/api/v1/products', $productPayload)->assertCreated();
    $this->withToken($fixture['plainKey'])->postJson('/api/v1/products', $productPayload)->assertUnprocessable();
});


it('deactivates customers and products without deleting their records', function () {
    $fixture = catalogResourceFixture();

    $customer = $fixture['company']->customers()->create([
        'document_type' => '6',
        'document_number' => '20777111222',
        'name' => 'Inactive customer',
    ]);

    $product = $fixture['company']->products()->create([
        'sku' => 'INACTIVE-001',
        'name' => 'Inactive product',
        'unit_code' => 'NIU',
        'unit_price' => 20,
        'currency' => 'PEN',
        'igv_affectation' => '10',
    ]);

    $this->withToken($fixture['plainKey'])
        ->deleteJson('/api/v1/customers/'.$customer->id.'?company_id='.$fixture['company']->id)
        ->assertNoContent();

    $this->withToken($fixture['plainKey'])
        ->deleteJson('/api/v1/products/'.$product->id.'?company_id='.$fixture['company']->id)
        ->assertNoContent();

    expect($customer->fresh()->is_active)->toBeFalse()
        ->and($product->fresh()->is_active)->toBeFalse();

    $this->withToken($fixture['plainKey'])
        ->getJson('/api/v1/customers?company_id='.$fixture['company']->id)
        ->assertOk()
        ->assertJsonMissing(['name' => 'Inactive customer']);

    $this->withToken($fixture['plainKey'])
        ->getJson('/api/v1/products?company_id='.$fixture['company']->id.'&include_inactive=true')
        ->assertOk()
        ->assertJsonFragment(['name' => 'Inactive product']);
});
