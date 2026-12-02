<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('electronic_documents', function (Blueprint $table): void {
            $table->decimal('discount_total', 14, 2)->default(0)->after('subtotal');
            $table->decimal('taxable_total', 14, 2)->default(0)->after('discount_total');
            $table->decimal('exempt_total', 14, 2)->default(0)->after('taxable_total');
            $table->decimal('unaffected_total', 14, 2)->default(0)->after('exempt_total');
        });

        Schema::table('document_items', function (Blueprint $table): void {
            $table->foreignId('product_id')->nullable()->after('electronic_document_id')->constrained()->noActionOnDelete();
            $table->string('product_sku', 50)->nullable()->after('product_id');
            $table->string('unit_code', 3)->nullable()->after('description');
            $table->decimal('discount_percent', 5, 2)->default(0)->after('unit_price');
            $table->decimal('discount_amount', 14, 2)->default(0)->after('discount_percent');
            $table->decimal('tax_rate', 5, 2)->default(0)->after('igv_affectation');
        });
    }

    public function down(): void
    {
        Schema::table('document_items', function (Blueprint $table): void {
            $table->dropForeign(['product_id']);
            $table->dropColumn(['product_id', 'product_sku', 'unit_code', 'discount_percent', 'discount_amount', 'tax_rate']);
        });

        Schema::table('electronic_documents', function (Blueprint $table): void {
            $table->dropColumn(['discount_total', 'taxable_total', 'exempt_total', 'unaffected_total']);
        });
    }
};
