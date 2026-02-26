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
        Schema::table('dropshipping_fees', function (Blueprint $table) {
            // Remove columns only if they exist
            if (Schema::hasColumn('dropshipping_fees', 'amount')) {
                $table->dropColumn('amount');
            }
            if (Schema::hasColumn('dropshipping_fees', 'currency')) {
                $table->dropColumn('currency');
            }
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        // Note: This migration only removes columns, rollback is not needed
        // If you need to restore, create a new migration
    }
};
