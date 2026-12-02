<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('customers', function (Blueprint $table): void {
            $table->string('phone', 30)->nullable();
            $table->char('country_code', 2)->default('PE');
            $table->string('ubigeo', 6)->nullable();
            $table->boolean('is_active')->default(true);
        });

        Schema::create('products', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained()->noActionOnDelete();
            $table->string('sku', 50);
            $table->string('name', 200);
            $table->string('description', 500)->nullable();
            $table->string('unit_code', 3);
            $table->decimal('unit_price', 14, 6);
            $table->char('currency', 3)->default('PEN');
            $table->string('igv_affectation', 2);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->unique(['company_id', 'sku']);
            $table->index(['company_id', 'is_active']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('products');

        Schema::table('customers', function (Blueprint $table): void {
            $table->dropColumn(['phone', 'country_code', 'ubigeo', 'is_active']);
        });
    }
};
