<?php

use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\HealthController;
use App\Http\Controllers\InvoiceController;
use App\Http\Controllers\Panel\ApiKeyController;
use App\Http\Controllers\Panel\CompanyController;
use App\Http\Controllers\Panel\IntegrationController;
use App\Http\Controllers\Panel\TenantController;
use App\Http\Controllers\Panel\TenantMemberController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::post('/login', LoginController::class)
    ->middleware('throttle:5,1')
    ->name('api.login');

Route::middleware('auth:sanctum')->group(function (): void {
    Route::get('/user', function (Request $request) {
        return $request->user();
    });

    Route::prefix('v1/panel')->name('panel.')->group(function (): void {
        Route::get('/tenants', [TenantController::class, 'index'])->name('tenants.index');
        Route::post('/tenants', [TenantController::class, 'store'])->name('tenants.store');

        Route::prefix('/tenants/{tenant}')->middleware('tenant.access')->group(function (): void {
            Route::get('/', [TenantController::class, 'show'])->name('tenants.show');
            Route::patch('/', [TenantController::class, 'update'])->name('tenants.update');

            Route::middleware('tenant.role:owner,admin')->group(function (): void {
                Route::get('/members', [TenantMemberController::class, 'index'])->name('members.index');
                Route::post('/members', [TenantMemberController::class, 'store'])->name('members.store');
                Route::patch('/members/{user}', [TenantMemberController::class, 'update'])->name('members.update');
                Route::delete('/members/{user}', [TenantMemberController::class, 'destroy'])->name('members.destroy');

                Route::get('/companies', [CompanyController::class, 'index'])->name('companies.index');
                Route::post('/companies', [CompanyController::class, 'store'])->name('companies.store');
                Route::get('/companies/{company}', [CompanyController::class, 'show'])->name('companies.show');
                Route::patch('/companies/{company}', [CompanyController::class, 'update'])->name('companies.update');
                Route::delete('/companies/{company}', [CompanyController::class, 'destroy'])->name('companies.destroy');

                Route::get('/integrations', [IntegrationController::class, 'index'])->name('integrations.index');
                Route::post('/integrations', [IntegrationController::class, 'store'])->name('integrations.store');
                Route::get('/integrations/{integration}', [IntegrationController::class, 'show'])->name('integrations.show');
                Route::patch('/integrations/{integration}', [IntegrationController::class, 'update'])->name('integrations.update');
                Route::put('/integrations/{integration}/companies', [IntegrationController::class, 'syncCompanies'])->name('integrations.companies.sync');
                Route::delete('/integrations/{integration}', [IntegrationController::class, 'destroy'])->name('integrations.destroy');

                Route::get('/integrations/{integration}/api-keys', [ApiKeyController::class, 'index'])->name('integrations.api-keys.index');
                Route::post('/integrations/{integration}/api-keys', [ApiKeyController::class, 'store'])->name('integrations.api-keys.store');
                Route::delete('/integrations/{integration}/api-keys/{apiKey}', [ApiKeyController::class, 'destroy'])->name('integrations.api-keys.destroy');
            });
        });
    });
});

Route::prefix('v1')->group(function (): void {
    Route::get('/health', HealthController::class);

    Route::middleware('integration.key')->group(function (): void {
        Route::post('/invoices', [InvoiceController::class, 'store']);
    });
});
