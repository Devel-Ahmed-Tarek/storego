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
            // Customer selected shipping from checkout (SideUp)
            $table->string('selected_courier_id')->nullable();
            $table->string('selected_courier_name')->nullable();
            $table->decimal('selected_shipping_price', 10, 2)->nullable();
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
