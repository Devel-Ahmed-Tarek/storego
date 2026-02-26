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
        Schema::table('plans', function (Blueprint $table) {
            $table->boolean('enable_coins')->default(false)->after('storage_limit');
            $table->integer('coins_amount')->default(0)->after('enable_coins')->comment('عدد الكوينز الممنوحة عند الاشتراك');
            $table->integer('coins_per_order')->default(1)->after('coins_amount')->comment('عدد الكوينز المطلوبة لكل طلب');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('plans', function (Blueprint $table) {
            $table->dropColumn(['enable_coins', 'coins_amount', 'coins_per_order']);
        });
    }
};
