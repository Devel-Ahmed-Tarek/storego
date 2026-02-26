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
        Schema::table('products', function (Blueprint $table) {
            $table->boolean('is_dropshipping_enabled')->default(false)->after('is_downloadable');
            $table->decimal('dropshipping_wholesale_price', 10, 2)->nullable()->after('is_dropshipping_enabled');
            $table->decimal('dropshipping_commission_percentage', 5, 2)->nullable()->after('dropshipping_wholesale_price');
            $table->integer('dropshipping_available_quantity')->nullable()->after('dropshipping_commission_percentage');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->dropColumn([
                'is_dropshipping_enabled',
                'dropshipping_wholesale_price',
                'dropshipping_commission_percentage',
                'dropshipping_available_quantity'
            ]);
        });
    }
};
