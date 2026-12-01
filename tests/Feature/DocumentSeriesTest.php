<?php

use App\Models\Company;
use App\Models\DocumentSeries;
use App\Models\Tenant;
use App\Models\User;
use App\Services\Billing\ReserveDocumentNumber;
use Illuminate\Validation\ValidationException;
use Laravel\Sanctum\Sanctum;

function createSeriesCompany(): Company
{
    $tenant = Tenant::query()->create([
        'name' => 'Tenant Series',
        'slug' => 'tenant-series-'.fake()->unique()->numerify('#####'),
        'status' => 'active',
    ]);

    return $tenant->companies()->create([
        'ruc' => fake()->unique()->numerify('20#########'),
        'legal_name' => 'Empresa Series SAC',
        'status' => 'active',
    ]);
}

it('reserves the next number and increments the series counter', function () {
    $company = createSeriesCompany();
    DocumentSeries::query()->create([
        'company_id' => $company->id,
        'document_type' => '01',
        'series' => 'F001',
        'next_number' => 1,
        'is_active' => true,
    ]);

    $service = app(ReserveDocumentNumber::class);

    expect($service->handle($company->id, '01', 'F001'))->toBe(1)
        ->and($service->handle($company->id, '01', 'F001'))->toBe(2)
        ->and($company->documentSeries()->first()->fresh()->next_number)->toBe(3);
});

it('does not reserve numbers from another company series', function () {
    $company = createSeriesCompany();
    $anotherCompany = createSeriesCompany();

    DocumentSeries::query()->create([
        'company_id' => $anotherCompany->id,
        'document_type' => '01',
        'series' => 'F001',
        'next_number' => 15,
        'is_active' => true,
    ]);

    expect(fn () => app(ReserveDocumentNumber::class)->handle($company->id, '01', 'F001'))
        ->toThrow(ValidationException::class);
});

it('does not reserve numbers from an inactive series', function () {
    $company = createSeriesCompany();
    DocumentSeries::query()->create([
        'company_id' => $company->id,
        'document_type' => '01',
        'series' => 'F001',
        'next_number' => 1,
        'is_active' => false,
    ]);

    expect(fn () => app(ReserveDocumentNumber::class)->handle($company->id, '01', 'F001'))
        ->toThrow(ValidationException::class);
});

it('seeds the supported SUNAT document type codes', function () {
    $this->seed(\Database\Seeders\SunatCatalogSeeder::class);

    $catalog = \App\Models\TaxCatalog::query()
        ->where('code', '01')
        ->with('items')
        ->firstOrFail();

    expect($catalog->items->pluck('description', 'code')->all())->toMatchArray([
        '01' => 'Factura',
        '03' => 'Boleta de venta',
        '07' => 'Nota de crédito',
        '08' => 'Nota de débito',
    ]);
});


it('allows tenant owners to configure a document series for their own company', function () {
    $company = createSeriesCompany();
    $user = User::factory()->create();
    $company->tenant->users()->attach($user->id, ['role' => 'owner']);
    $this->seed(\Database\Seeders\SunatCatalogSeeder::class);
    Sanctum::actingAs($user);

    $this->postJson("/api/v1/panel/tenants/{$company->tenant_id}/companies/{$company->id}/document-series", [
        'document_type' => '01',
        'series' => 'F001',
        'next_number' => 25,
    ])->assertCreated()
        ->assertJsonPath('data.document_type', '01')
        ->assertJsonPath('data.series', 'F001')
        ->assertJsonPath('data.next_number', 25);
});

it('does not allow a tenant owner to configure a series for another tenant company', function () {
    $company = createSeriesCompany();
    $otherCompany = createSeriesCompany();
    $user = User::factory()->create();
    $company->tenant->users()->attach($user->id, ['role' => 'owner']);
    $this->seed(\Database\Seeders\SunatCatalogSeeder::class);
    Sanctum::actingAs($user);

    $this->postJson("/api/v1/panel/tenants/{$company->tenant_id}/companies/{$otherCompany->id}/document-series", [
        'document_type' => '01',
        'series' => 'F001',
    ])->assertNotFound();
});
