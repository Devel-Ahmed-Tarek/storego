<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Models\Plan;
use App\Models\Store;
use App\Services\CoinService;
use Illuminate\Console\Command;

class SubscribeToCoinsPlan extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'coins:subscribe {email?} {--plan=}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Subscribe a company to coins plan and initialize coins';

    protected $coinService;

    public function __construct(CoinService $coinService)
    {
        parent::__construct();
        $this->coinService = $coinService;
    }

    /**
     * Execute the console command.
     */
    public function handle()
    {
        // Get or find the coins plan
        $planName = $this->option('plan') ?: 'Coins Demo Plan';
        $plan = Plan::where('name', $planName)->first();

        if (!$plan) {
            $this->error("خطة '{$planName}' غير موجودة!");
            $this->info("الخطط المتاحة:");
            Plan::where('enable_coins', true)->get()->each(function ($p) {
                $this->line("  - {$p->name} (ID: {$p->id})");
            });
            return 1;
        }

        if (!$plan->enable_coins) {
            $this->error("الخطة '{$planName}' لا تستخدم نظام الكوينز!");
            return 1;
        }

        // Get user email
        $email = $this->argument('email');

        if (!$email) {
            // List all companies
            $companies = User::where('type', 'company')->get();

            if ($companies->isEmpty()) {
                $this->error("لا توجد شركات في النظام!");
                return 1;
            }

            $this->info("الشركات المتاحة:");
            $companies->each(function ($company, $index) {
                $this->line("  " . ($index + 1) . ". {$company->name} ({$company->email})");
            });

            $choice = $this->ask("اختر رقم الشركة أو أدخل البريد الإلكتروني:");

            if (is_numeric($choice)) {
                $selectedCompany = $companies->get($choice - 1);
                if (!$selectedCompany) {
                    $this->error("رقم غير صحيح!");
                    return 1;
                }
                $email = $selectedCompany->email;
            } else {
                $email = $choice;
            }
        }

        // Find user
        $user = User::where('email', $email)->where('type', 'company')->first();

        if (!$user) {
            $this->error("الشركة بالبريد الإلكتروني '{$email}' غير موجودة!");
            return 1;
        }

        $this->info("تم العثور على الشركة: {$user->name} ({$user->email})");

        // Check if already subscribed to coins plan
        if ($user->plan_id == $plan->id) {
            $this->warn("الشركة مشتركة بالفعل في هذه الخطة!");

            if (!$this->confirm("هل تريد إعادة تهيئة الكوينز للمتاجر؟", false)) {
                return 0;
            }
        } else {
            // Subscribe to plan
            $user->plan_id = $plan->id;
            $user->save();
            $this->info("✓ تم الاشتراك في الخطة: {$plan->name}");
        }

        // Add coins permissions to user
        $coinsPermissions = ['manage-coins', 'view-coins', 'purchase-coins'];
        foreach ($coinsPermissions as $permissionName) {
            if (!$user->hasPermissionTo($permissionName)) {
                $user->givePermissionTo($permissionName);
                $this->info("✓ تم إضافة صلاحية: {$permissionName}");
            }
        }

        // Get all stores for this user
        $stores = Store::where('user_id', $user->id)->get();

        if ($stores->isEmpty()) {
            $this->warn("لا توجد متاجر لهذه الشركة!");
            if ($this->confirm("هل تريد إنشاء متجر جديد؟", true)) {
                $storeName = $this->ask("اسم المتجر:", $user->name . " Store");
                $store = Store::create([
                    'name' => $storeName,
                    'slug' => \Str::slug($storeName),
                    'user_id' => $user->id,
                    'is_active' => true,
                ]);
                $stores = collect([$store]);
                $this->info("✓ تم إنشاء المتجر: {$store->name}");
            } else {
                return 0;
            }
        }

        // Initialize coins for each store
        $this->info("\nتهيئة الكوينز للمتاجر:");
        $this->newLine();

        foreach ($stores as $store) {
            $this->line("المتجر: {$store->name}");

            // Check if coins already initialized
            if ($store->total_coins > 0 && !$this->confirm("  المتجر لديه كوينز بالفعل. هل تريد إعادة التهيئة؟", false)) {
                $this->line("  ⏭️  تم التخطي");
                continue;
            }

            // Initialize coins
            $success = $this->coinService->initializeStoreCoins($store, $plan);

            if ($success) {
                $store->refresh();
                $this->info("  ✓ تم تهيئة {$store->coins_balance} كوينز");
                $this->line("     - الرصيد الحالي: {$store->coins_balance}");
                $this->line("     - إجمالي الكوينز: {$store->total_coins}");
                $this->line("     - الكوينز لكل طلب: {$plan->coins_per_order}");
            } else {
                $this->error("  ✗ فشل في تهيئة الكوينز");
            }
        }

        $this->newLine();
        $this->info("✅ تم بنجاح!");
        $this->line("الشركة: {$user->name}");
        $this->line("الخطة: {$plan->name}");
        $this->line("عدد المتاجر: {$stores->count()}");
        $this->line("الكوينز عند الاشتراك: {$plan->coins_amount}");
        $this->line("الكوينز لكل طلب: {$plan->coins_per_order}");

        return 0;
    }
}
