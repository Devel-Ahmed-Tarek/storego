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
        // Check if column doesn't exist before adding
        if (!Schema::hasColumn('products', 'dropshipping_category_id')) {
            Schema::table('products', function (Blueprint $table) {
                $table->foreignId('dropshipping_category_id')
                    ->nullable()
                    ->after('dropshipping_available_quantity')
                    ->constrained('categories')
                    ->nullOnDelete();
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (Schema::hasColumn('products', 'dropshipping_category_id')) {
            Schema::table('products', function (Blueprint $table) {
                $table->dropForeign(['dropshipping_category_id']);
                $table->dropColumn('dropshipping_category_id');
            });
        }
    }
};
