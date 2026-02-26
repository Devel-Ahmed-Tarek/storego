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
        Schema::table('dropshipping_store_products', function (Blueprint $table) {
            if (!Schema::hasColumn('dropshipping_store_products', 'category_id')) {
                $table->foreignId('category_id')
                      ->nullable()
                      ->after('dropshipping_fee_id')
                      ->constrained('categories')
                      ->nullOnDelete();
            }
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('dropshipping_store_products', function (Blueprint $table) {
            if (Schema::hasColumn('dropshipping_store_products', 'category_id')) {
                $table->dropForeign(['category_id']);
                $table->dropColumn('category_id');
            }
        });
    }
};
