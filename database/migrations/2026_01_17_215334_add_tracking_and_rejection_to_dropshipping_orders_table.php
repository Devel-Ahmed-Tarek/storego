<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('dropshipping_orders', function (Blueprint $table) {
            // Add rejection fields
            if (!Schema::hasColumn('dropshipping_orders', 'rejected_at')) {
                $table->timestamp('rejected_at')->nullable()->after('delivered_at');
            }
            if (!Schema::hasColumn('dropshipping_orders', 'rejection_reason')) {
                $table->text('rejection_reason')->nullable()->after('rejected_at');
            }
            
            // Add shipping management fields
            if (!Schema::hasColumn('dropshipping_orders', 'tracking_number')) {
                $table->string('tracking_number')->nullable()->after('rejection_reason');
            }
            if (!Schema::hasColumn('dropshipping_orders', 'shipping_managed_at')) {
                $table->timestamp('shipping_managed_at')->nullable()->after('tracking_number');
            }
        });
        
        // Update status enum to include 'rejected'
        DB::statement("ALTER TABLE dropshipping_orders MODIFY COLUMN status ENUM('pending_confirmation', 'confirmed', 'rejected', 'shipped', 'delivered', 'cancelled') DEFAULT 'pending_confirmation'");
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('dropshipping_orders', function (Blueprint $table) {
            if (Schema::hasColumn('dropshipping_orders', 'rejected_at')) {
                $table->dropColumn('rejected_at');
            }
            if (Schema::hasColumn('dropshipping_orders', 'rejection_reason')) {
                $table->dropColumn('rejection_reason');
            }
            if (Schema::hasColumn('dropshipping_orders', 'tracking_number')) {
                $table->dropColumn('tracking_number');
            }
            if (Schema::hasColumn('dropshipping_orders', 'shipping_managed_at')) {
                $table->dropColumn('shipping_managed_at');
            }
        });
        
        // Revert status enum
        DB::statement("ALTER TABLE dropshipping_orders MODIFY COLUMN status ENUM('pending_confirmation', 'confirmed', 'shipped', 'delivered', 'cancelled') DEFAULT 'pending_confirmation'");
    }
};
