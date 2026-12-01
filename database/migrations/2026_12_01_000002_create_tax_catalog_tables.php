<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tax_catalogs', function (Blueprint $table): void {
            $table->id();
            $table->string('code', 10)->unique();
            $table->string('name', 150);
            $table->string('source', 50)->default('SUNAT');
            $table->string('source_version', 30)->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('tax_catalog_items', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tax_catalog_id')->constrained()->noActionOnDelete();
            $table->string('code', 20);
            $table->string('description', 255);
            $table->boolean('is_active')->default(true);
            $table->date('valid_from')->nullable();
            $table->date('valid_until')->nullable();
            $table->json('metadata')->nullable();
            $table->timestamps();
            $table->unique(['tax_catalog_id', 'code']);
            $table->index(['tax_catalog_id', 'is_active']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tax_catalog_items');
        Schema::dropIfExists('tax_catalogs');
    }
};
