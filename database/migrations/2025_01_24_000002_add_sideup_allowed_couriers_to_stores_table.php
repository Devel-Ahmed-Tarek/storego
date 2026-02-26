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
        Schema::table('stores', function (Blueprint $table) {
            // Store allowed couriers as JSON array
            // Example: ["aramex", "fedex", "jt"]
            // If null or empty, all couriers are allowed
            $table->json('sideup_allowed_couriers')->nullable()->after('enable_sideup_shipping');
            
            // Default pickup location for this store
            $table->unsignedBigInteger('sideup_default_pickup_location')->nullable()->after('sideup_allowed_couriers');
            
            // Default zone for domestic shipping
            $table->unsignedBigInteger('sideup_default_zone')->nullable()->after('sideup_default_pickup_location');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('stores', function (Blueprint $table) {
            $table->dropColumn([
                'sideup_allowed_couriers',
                'sideup_default_pickup_location',
                'sideup_default_zone',
            ]);
        });
    }
};
