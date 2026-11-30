<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tenants', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->string('slug')->unique();
            $table->string('status', 20)->default('active');
            $table->timestamps();
        });

        Schema::create('tenant_users', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->noActionOnDelete();
            $table->foreignId('user_id')->constrained()->noActionOnDelete();
            $table->string('role', 30)->default('operator');
            $table->timestamps();
            $table->unique(['tenant_id', 'user_id']);
        });

        Schema::create('companies', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->noActionOnDelete();
            $table->char('ruc', 11);
            $table->string('legal_name');
            $table->string('trade_name')->nullable();
            $table->string('address')->nullable();
            $table->string('ubigeo', 6)->nullable();
            $table->string('status', 20)->default('active');
            $table->timestamps();
            $table->unique(['tenant_id', 'ruc']);
        });

        Schema::create('integrations', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->noActionOnDelete();
            $table->string('name');
            $table->text('description')->nullable();
            $table->string('status', 20)->default('active');
            $table->timestamps();
        });

        Schema::create('integration_companies', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('integration_id')->constrained()->noActionOnDelete();
            $table->foreignId('company_id')->constrained()->noActionOnDelete();
            $table->string('status', 20)->default('active');
            $table->timestamps();
            $table->unique(['integration_id', 'company_id']);
        });

        Schema::create('api_keys', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('integration_id')->constrained()->noActionOnDelete();
            $table->string('name');
            $table->string('key_prefix', 12)->index();
            $table->string('key_hash');
            $table->timestamp('last_used_at')->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->timestamp('revoked_at')->nullable();
            $table->timestamps();
        });

        Schema::create('customers', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained()->noActionOnDelete();
            $table->string('document_type', 2);
            $table->string('document_number', 20);
            $table->string('name', 200);
            $table->string('email')->nullable();
            $table->string('address')->nullable();
            $table->timestamps();
            $table->unique(['company_id', 'document_type', 'document_number']);
        });

        Schema::create('document_series', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained()->noActionOnDelete();
            $table->string('document_type', 2);
            $table->string('series', 4);
            $table->unsignedBigInteger('next_number')->default(1);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->unique(['company_id', 'document_type', 'series']);
        });

        Schema::create('electronic_documents', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained();
            $table->foreignId('company_id')->constrained();
            $table->foreignId('integration_id')->constrained();
            $table->string('document_type', 2);
            $table->string('series', 4);
            $table->unsignedBigInteger('number');
            $table->date('issue_date');
            $table->char('currency', 3);
            $table->json('customer_snapshot');
            $table->decimal('subtotal', 14, 2);
            $table->decimal('igv', 14, 2);
            $table->decimal('total', 14, 2);
            $table->string('internal_status', 30)->default('queued');
            $table->string('sunat_status', 30)->nullable();
            $table->timestamps();
            $table->unique(['company_id', 'document_type', 'series', 'number']);
            $table->index(['tenant_id', 'company_id', 'created_at']);
        });

        Schema::create('document_items', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('electronic_document_id')->constrained()->noActionOnDelete();
            $table->string('description', 500);
            $table->decimal('quantity', 14, 4);
            $table->decimal('unit_price', 14, 6);
            $table->decimal('line_subtotal', 14, 2);
            $table->decimal('igv_amount', 14, 2)->default(0);
            $table->decimal('line_total', 14, 2);
            $table->string('igv_affectation', 2);
            $table->timestamps();
        });

        Schema::create('idempotency_records', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('integration_id')->constrained()->noActionOnDelete();
            $table->string('idempotency_key', 100);
            $table->char('request_hash', 64);
            $table->foreignId('electronic_document_id')->nullable()->constrained()->nullOnDelete();
            $table->string('status', 20)->default('processing');
            $table->timestamps();
            $table->unique(['integration_id', 'idempotency_key']);
        });

        Schema::create('sunat_submissions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('electronic_document_id')->constrained()->noActionOnDelete();
            $table->string('operation', 30);
            $table->string('ticket', 100)->nullable();
            $table->string('request_payload_path')->nullable();
            $table->string('response_code', 20)->nullable();
            $table->text('response_description')->nullable();
            $table->string('status', 30)->default('pending');
            $table->timestamp('submitted_at')->nullable();
            $table->timestamp('responded_at')->nullable();
            $table->timestamps();
        });

        Schema::create('document_artifacts', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('electronic_document_id')->constrained()->noActionOnDelete();
            $table->string('type', 20);
            $table->string('disk', 30)->default('local');
            $table->string('path');
            $table->char('checksum_sha256', 64);
            $table->timestamps();
            $table->unique(['electronic_document_id', 'type']);
        });

        Schema::create('webhook_endpoints', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('integration_id')->constrained()->noActionOnDelete();
            $table->string('url', 2048);
            $table->text('secret_encrypted');
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('webhook_deliveries', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('webhook_endpoint_id')->constrained()->noActionOnDelete();
            $table->string('event', 100);
            $table->json('payload');
            $table->unsignedInteger('attempts')->default(0);
            $table->timestamp('delivered_at')->nullable();
            $table->text('last_error')->nullable();
            $table->timestamps();
        });

        Schema::create('audit_logs', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('action', 100);
            $table->string('subject_type', 100)->nullable();
            $table->string('subject_id', 100)->nullable();
            $table->json('metadata')->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        foreach ([
            'audit_logs',
            'webhook_deliveries',
            'webhook_endpoints',
            'document_artifacts',
            'sunat_submissions',
            'idempotency_records',
            'document_items',
            'electronic_documents',
            'document_series',
            'customers',
            'api_keys',
            'integration_companies',
            'integrations',
            'companies',
            'tenant_users',
            'tenants',
        ] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
