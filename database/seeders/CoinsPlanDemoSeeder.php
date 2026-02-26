<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use App\Models\Plan;

class CoinsPlanDemoSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        // إنشاء خطة تجريبية بنظام الكوينز
        Plan::updateOrCreate(
            ['name' => 'Coins Demo Plan'], // البحث بالاسم
            [
                'name' => 'Coins Demo Plan',
                'price' => 0, // مجانية للاختبار
                'yearly_price' => 0,
                'duration' => 'monthly',
                'description' => 'خطة تجريبية بنظام الكوينز - للاختبار فقط',
                'max_stores' => 1,
                'max_users_per_store' => 5,
                'max_products_per_store' => 100,
                'storage_limit' => 10,
                'themes' => null, // جميع القوالب متاحة
                'enable_custdomain' => 'off',
                'enable_custsubdomain' => 'off',
                'enable_branding' => 'off',
                'pwa_business' => 'on',
                'enable_chatgpt' => 'off',
                'enable_custom_pages' => 'on',
                'enable_blog' => 'on',
                'enable_shipping_method' => 'on',
                'is_trial' => null,
                'trial_day' => 0,
                'is_plan_enable' => 'on',
                'is_default' => false,
                'module' => null,
                // إعدادات الكوينز
                'enable_coins' => true, // ✅ تفعيل نظام الكوينز
                'coins_amount' => 1000, // 1000 كوينز عند الاشتراك
                'coins_per_order' => 5, // 5 كوينز لكل طلب
            ]
        );

        $this->command->info('✅ تم إنشاء خطة تجريبية بنظام الكوينز بنجاح!');
        $this->command->info('📋 اسم الخطة: Coins Demo Plan');
        $this->command->info('💰 السعر: مجاني (0)');
        $this->command->info('🪙 الكوينز عند الاشتراك: 1000');
        $this->command->info('🪙 الكوينز لكل طلب: 5');
    }
}
