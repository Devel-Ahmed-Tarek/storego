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
            $table->integer('coins_used')->default(0)->after('coupon_discount')->comment('عدد الكوينز المستخدمة في هذا الطلب');
            $table->decimal('coins_cost', 10, 2)->default(0)->after('coins_used')->comment('قيمة الكوينز المستخدمة (إن وجد)');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->dropColumn(['coins_used', 'coins_cost']);
        });
    }
};
