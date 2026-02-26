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
            // SideUp Integration Fields
            $table->unsignedBigInteger('sideup_order_id')->nullable()->after('tracking_number');
            $table->string('sideup_shipment_code', 50)->nullable()->after('sideup_order_id');
            $table->string('sideup_tracking_code', 100)->nullable()->after('sideup_shipment_code');
            $table->string('sideup_status', 50)->nullable()->after('sideup_tracking_code');
            $table->string('sideup_courier', 50)->nullable()->after('sideup_status');
            $table->boolean('is_international_shipping')->default(false)->after('sideup_courier');
            $table->timestamp('sideup_synced_at')->nullable()->after('is_international_shipping');
            
            // Add indexes for faster lookups
            $table->index('sideup_order_id');
            $table->index('sideup_shipment_code');
            $table->index('sideup_status');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->dropIndex(['sideup_order_id']);
            $table->dropIndex(['sideup_shipment_code']);
            $table->dropIndex(['sideup_status']);
            
            $table->dropColumn([
                'sideup_order_id',
                'sideup_shipment_code',
                'sideup_tracking_code',
                'sideup_status',
                'sideup_courier',
                'is_international_shipping',
                'sideup_synced_at',
            ]);
        });
    }
};
