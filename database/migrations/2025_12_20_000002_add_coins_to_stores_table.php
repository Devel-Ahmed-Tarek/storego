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
            $table->integer('coins_balance')->default(0)->after('pwa_orientation')->comment('رصيد الكوينز الحالي');
            $table->integer('total_coins')->default(0)->after('coins_balance')->comment('إجمالي الكوينز المستلمة');
            $table->integer('used_coins')->default(0)->after('total_coins')->comment('إجمالي الكوينز المستخدمة');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('stores', function (Blueprint $table) {
            $table->dropColumn(['coins_balance', 'total_coins', 'used_coins']);
        });
    }
};
