<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('product_skus', function (Blueprint $table) {
            //
                        // ✅ 1. Verificar si existe el campo semaphore (por si acaso)
            if (!Schema::hasColumn('product_skus', 'semaphore')) {
                $table->boolean('semaphore')->default(true)->after('offer');
            }

            // ✅ 2. Índice compuesto para TODAS las subconsultas de shop()
            // Optimiza: sku_ids, flavor_ids, size_ids, empaque_ids, min_price, max_price
            $table->index(['product_id', 'semaphore'], 'idx_skus_product_semaphore');

            // ✅ 3. Índice compuesto para has_offer
            // Optimiza: has_offer en shop(), mostSaled(), flashOffers()
            $table->index(['product_id', 'offer', 'semaphore'], 'idx_skus_product_offer_semaphore');

            // ✅ 4. Índice para la subconsulta de total_sold en mostSaled()
            // Optimiza: SUM(quantity) en sale_order_details
            // (Esto va en la tabla sale_order_details, ver abajo)
        });

        // ✅ 5. Índice para sale_order_details (usado en mostSaled)
        Schema::table('sale_order_details', function (Blueprint $table) {
            $table->index('product_id', 'idx_sale_details_product_id');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('product_skus', function (Blueprint $table) {
            //
                    Schema::table('product_skus', function (Blueprint $table) {
            $table->dropIndex('idx_skus_product_semaphore');
            $table->dropIndex('idx_skus_product_offer_semaphore');
        });

        Schema::table('sale_order_details', function (Blueprint $table) {
            $table->dropIndex('idx_sale_details_product_id');
        });
        });
    }
};
