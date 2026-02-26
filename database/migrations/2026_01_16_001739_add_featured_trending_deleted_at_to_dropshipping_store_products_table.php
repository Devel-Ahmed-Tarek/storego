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
            if (!Schema::hasColumn('dropshipping_store_products', 'is_featured')) {
                $table->boolean('is_featured')->default(false)->after('is_available');
            }
            if (!Schema::hasColumn('dropshipping_store_products', 'is_trending')) {
                $table->boolean('is_trending')->default(false)->after('is_featured');
            }
            if (!Schema::hasColumn('dropshipping_store_products', 'deleted_at')) {
                $table->softDeletes();
            }
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('dropshipping_store_products', function (Blueprint $table) {
            if (Schema::hasColumn('dropshipping_store_products', 'is_featured')) {
                $table->dropColumn('is_featured');
            }
            if (Schema::hasColumn('dropshipping_store_products', 'is_trending')) {
                $table->dropColumn('is_trending');
            }
            if (Schema::hasColumn('dropshipping_store_products', 'deleted_at')) {
                $table->dropSoftDeletes();
            }
        });
    }
};
