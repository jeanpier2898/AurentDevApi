<?php

use App\Models\ApiKey;
use App\Models\Company;
use App\Models\Integration;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Laravel\Sanctum\Sanctum;

function panelTenantFixture(string $role = 'owner'): array
{
    $tenant = Tenant::query()->create([
        'name' => 'Tenant Panel',
        'slug' => 'tenant-panel-'.fake()->unique()->numerify('#####'),
        'status' => 'active',
    ]);

    $user = User::factory()->create();
    $tenant->users()->attach($user->id, ['role' => $role]);

    return compact('tenant', 'user');
}

it('allows tenant owners to create companies inside their tenant', function () {
    $fixture = panelTenantFixture();
    Sanctum::actingAs($fixture['user']);

    $this->postJson("/api/v1/panel/tenants/{$fixture['tenant']->id}/companies", [
        'ruc' => '20123456789',
        'legal_name' => 'Empresa Panel SAC',
        'trade_name' => 'Panel',
    ])->assertCreated()
        ->assertJsonPath('data.tenant_id', $fixture['tenant']->id)
        ->assertJsonPath('data.status', 'active');
});

it('hides companies belonging to another tenant', function () {
    $first = panelTenantFixture();
    $second = panelTenantFixture();
    $company = $second['tenant']->companies()->create([
        'ruc' => '20987654321',
        'legal_name' => 'Empresa Ajena SAC',
        'status' => 'active',
    ]);

    Sanctum::actingAs($first['user']);

    $this->getJson("/api/v1/panel/tenants/{$first['tenant']->id}/companies/{$company->id}")
        ->assertNotFound();
});

it('prevents tenant operators from managing companies', function () {
    $fixture = panelTenantFixture('operator');
    Sanctum::actingAs($fixture['user']);

    $this->postJson("/api/v1/panel/tenants/{$fixture['tenant']->id}/companies", [
        'ruc' => '20123456789',
        'legal_name' => 'No Permitida SAC',
    ])->assertForbidden();
});

it('allows an owner to create integrations assign companies and issue an API key', function () {
    $fixture = panelTenantFixture();
    Sanctum::actingAs($fixture['user']);

    $company = $fixture['tenant']->companies()->create([
        'ruc' => '20123456789',
        'legal_name' => 'Empresa Integrada SAC',
        'status' => 'active',
    ]);

    $integrationResponse = $this->postJson("/api/v1/panel/tenants/{$fixture['tenant']->id}/integrations", [
        'name' => 'ERP de pruebas',
        'description' => 'Integración de pruebas',
    ])->assertCreated();

    $integrationId = $integrationResponse->json('data.id');

    $this->putJson("/api/v1/panel/tenants/{$fixture['tenant']->id}/integrations/{$integrationId}/companies", [
        'company_ids' => [$company->id],
    ])->assertOk()
        ->assertJsonPath('data.companies.0.id', $company->id);

    $keyResponse = $this->postJson("/api/v1/panel/tenants/{$fixture['tenant']->id}/integrations/{$integrationId}/api-keys", [
        'name' => 'Clave de ERP',
    ])->assertCreated()
        ->assertJsonPath('warning', 'Esta clave se muestra una sola vez. Guárdala en un lugar seguro.');

    $plainKey = $keyResponse->json('data.key');
    $apiKey = ApiKey::query()->findOrFail($keyResponse->json('data.id'));

    expect($plainKey)->toStartWith('aur_')
        ->and(Hash::check($plainKey, $apiKey->key_hash))->toBeTrue()
        ->and($apiKey->key_hash)->not->toBe($plainKey);

    $this->deleteJson("/api/v1/panel/tenants/{$fixture['tenant']->id}/integrations/{$integrationId}/api-keys/{$apiKey->id}")
        ->assertNoContent();

    expect($apiKey->fresh()->revoked_at)->not->toBeNull();
});

it('prevents tenant admins from granting administrator privileges', function () {
    $fixture = panelTenantFixture('admin');
    Sanctum::actingAs($fixture['user']);
    $newUser = User::factory()->create();

    $this->postJson("/api/v1/panel/tenants/{$fixture['tenant']->id}/members", [
        'email' => $newUser->email,
        'role' => 'admin',
    ])->assertForbidden();

    $this->postJson("/api/v1/panel/tenants/{$fixture['tenant']->id}/members", [
        'email' => $newUser->email,
        'role' => 'operator',
    ])->assertCreated();
});

it('prevents removing the last tenant owner', function () {
    $fixture = panelTenantFixture();
    Sanctum::actingAs($fixture['user']);

    $this->deleteJson("/api/v1/panel/tenants/{$fixture['tenant']->id}/members/{$fixture['user']->id}")
        ->assertStatus(409);

    expect($fixture['tenant']->fresh()->users()->wherePivot('role', 'owner')->count())->toBe(1);
});

it('allows platform administrators to create tenants and assign their owners', function () {
    $platformAdmin = User::factory()->create();
    $platformAdmin->forceFill(['is_platform_admin' => true])->save();
    $owner = User::factory()->create();
    Sanctum::actingAs($platformAdmin);

    $this->postJson('/api/v1/panel/tenants', [
        'name' => 'Nuevo Cliente',
        'slug' => 'nuevo-cliente',
        'owner_user_id' => $owner->id,
    ])->assertCreated()
        ->assertJsonPath('data.users.0.id', $owner->id);

    expect($owner->fresh()->tenants()->wherePivot('role', 'owner')->exists())->toBeTrue();
});

it('does not allow regular tenant users to access a suspended tenant', function () {
    $fixture = panelTenantFixture();
    $fixture['tenant']->update(['status' => 'suspended']);
    Sanctum::actingAs($fixture['user']);

    $this->getJson("/api/v1/panel/tenants/{$fixture['tenant']->id}")
        ->assertNotFound();
});


it('rejects assigning a company from another tenant to an integration', function () {
    $first = panelTenantFixture();
    $second = panelTenantFixture();
    $integration = $first['tenant']->integrations()->create([
        'name' => 'ERP Alpha',
        'status' => 'active',
    ]);
    $foreignCompany = $second['tenant']->companies()->create([
        'ruc' => '20987654321',
        'legal_name' => 'Empresa Externa SAC',
        'status' => 'active',
    ]);

    Sanctum::actingAs($first['user']);

    $this->putJson("/api/v1/panel/tenants/{$first['tenant']->id}/integrations/{$integration->id}/companies", [
        'company_ids' => [$foreignCompany->id],
    ])->assertUnprocessable();

    expect($integration->fresh()->companies)->toHaveCount(0);
});

it('prevents the last owner from being demoted', function () {
    $fixture = panelTenantFixture();
    $platformAdmin = User::factory()->create();
    $platformAdmin->forceFill(['is_platform_admin' => true])->save();
    Sanctum::actingAs($platformAdmin);

    $this->patchJson("/api/v1/panel/tenants/{$fixture['tenant']->id}/members/{$fixture['user']->id}", [
        'role' => 'admin',
    ])->assertStatus(409);

    expect($fixture['tenant']->fresh()->users()->wherePivot('role', 'owner')->count())->toBe(1);
});
