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
            $table->foreignId('dropshipping_fee_id')->nullable()->after('selling_price')->constrained('dropshipping_fees')->nullOnDelete();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('dropshipping_store_products', function (Blueprint $table) {
            $table->dropForeign(['dropshipping_fee_id']);
            $table->dropColumn('dropshipping_fee_id');
        });
    }
};
