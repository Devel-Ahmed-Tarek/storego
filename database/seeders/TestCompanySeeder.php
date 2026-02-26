<?php

namespace Database\Seeders;

use App\Models\User;
use App\Models\Plan;
use App\Models\Store;
use App\Models\StoreConfiguration;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\DB;

class TestCompanySeeder extends Seeder
{
    /**
     * Run the database seeds.
     * 
     * This seeder creates a test company for Dropshipping testing
     */
    public function run(): void
    {
        // Get a plan that supports coins (for dropshipping)
        $coinsPlan = Plan::where('enable_coins', true)->first();

        if (!$coinsPlan) {
            $this->command->error('No coins-enabled plan found. Please create a plan with enable_coins = true first.');
            return;
        }

        // Skip store creation during user creation
        User::$skipStoreCreation = true;

        // Create test company
        $testCompany = User::firstOrCreate(
            ['email' => 'test-company@example.com'],
            [
                'name' => 'شركة تجريبية',
                'email_verified_at' => now(),
                'password' => Hash::make('password'),
                'type' => 'company',
                'lang' => 'ar',
                'mode' => 'light',
                'plan_id' => $coinsPlan->id,
                'plan_is_active' => 1,
                'plan_expire_date' => now()->addYear(),
                'status' => 'active',
                'is_enable_login' => 1,
                'referral_code' => 'TEST' . rand(1000, 9999),
            ]
        );

        // Assign company role
        if (!$testCompany->hasRole('company')) {
            $testCompany->assignRole('company');
        }

        // Create default settings and assign role
        defaultRoleAndSetting($testCompany);

        // Assign coins permissions explicitly
        $coinsPermissions = ['manage-coins', 'view-coins', 'purchase-coins'];
        $permissionsAdded = [];
        foreach ($coinsPermissions as $permissionName) {
            if (!$testCompany->hasPermissionTo($permissionName)) {
                $testCompany->givePermissionTo($permissionName);
                $permissionsAdded[] = $permissionName;
            }
        }

        if (!empty($permissionsAdded)) {
            $this->command->info('✅ تم إضافة صلاحيات الكوينز: ' . implode(', ', $permissionsAdded));
        } else {
            $this->command->info('ℹ️  صلاحيات الكوينز موجودة بالفعل');
        }

        // Re-enable store creation
        User::$skipStoreCreation = false;

        // Create a store for the test company if it doesn't exist
        $store = Store::firstOrCreate(
            [
                'user_id' => $testCompany->id,
                'slug' => 'test-company-store'
            ],
            [
                'name' => 'متجر الشركة التجريبية',
                'slug' => 'test-company-store',
                'description' => 'متجر تجريبي لاختبار نظام الدروب شيبنج',
                'theme' => 'default',
                'email' => $testCompany->email,
                'is_active' => true,
            ]
        );

        // Set as current store
        if (!$testCompany->current_store) {
            $testCompany->update(['current_store' => $store->id]);
        }

        // Create StoreConfiguration with default values
        StoreConfiguration::updateOrCreate(
            ['store_id' => $store->id, 'key' => 'store_status'],
            ['value' => 'true']
        );
        StoreConfiguration::updateOrCreate(
            ['store_id' => $store->id, 'key' => 'maintenance_mode'],
            ['value' => 'false']
        );
        StoreConfiguration::updateOrCreate(
            ['store_id' => $store->id, 'key' => 'logo'],
            ['value' => '/storage/media/logo.png']
        );
        StoreConfiguration::updateOrCreate(
            ['store_id' => $store->id, 'key' => 'favicon'],
            ['value' => '']
        );

        // Copy settings from superadmin for the company
        if (function_exists('copySettingsFromSuperAdmin')) {
            copySettingsFromSuperAdmin($testCompany->id, $store->id);
        }

        $this->command->info('Test company created successfully!');
        $this->command->info('Email: test-company@example.com');
        $this->command->info('Password: password');
        $this->command->info('Plan: ' . $coinsPlan->name . ' (Coins enabled: ' . ($coinsPlan->enable_coins ? 'Yes' : 'No') . ')');
        $this->command->info('Store: ' . $store->name . ' (ID: ' . $store->id . ')');
        $this->command->info('Store URL: ' . config('app.url') . '/store/' . $store->slug);
    }
}
