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
        Schema::table('orders', function (Blueprint $table) {
            // Customer selected shipping from checkout
            if (!Schema::hasColumn('orders', 'selected_courier_id')) {
                $table->string('selected_courier_id')->nullable()->after('sideup_synced_at');
            }
            if (!Schema::hasColumn('orders', 'selected_courier_name')) {
                $table->string('selected_courier_name')->nullable()->after('selected_courier_id');
            }
            if (!Schema::hasColumn('orders', 'selected_shipping_price')) {
                $table->decimal('selected_shipping_price', 10, 2)->nullable()->after('selected_courier_name');
            }
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->dropColumn([
                'selected_courier_id',
                'selected_courier_name',
                'selected_shipping_price',
            ]);
        });
    }
};
