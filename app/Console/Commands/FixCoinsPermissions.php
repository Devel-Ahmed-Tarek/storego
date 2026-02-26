<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Models\Plan;
use Illuminate\Console\Command;

class FixCoinsPermissions extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'coins:fix-permissions {--all : Fix all companies with coins plans}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Fix coins permissions for companies that have coins-enabled plans but missing permissions';

    /**
     * Execute the console command.
     */
    public function handle()
    {
        $coinsPermissions = ['manage-coins', 'view-coins', 'purchase-coins'];
        
        if ($this->option('all')) {
            // Fix all companies with coins plans
            $companies = User::where('type', 'company')
                ->whereHas('plan', function ($query) {
                    $query->where('enable_coins', true);
                })
                ->get();
            
            $this->info("Found {$companies->count()} companies with coins-enabled plans");
            
            $fixed = 0;
            foreach ($companies as $company) {
                $added = [];
                foreach ($coinsPermissions as $permissionName) {
                    if (!$company->hasPermissionTo($permissionName)) {
                        $company->givePermissionTo($permissionName);
                        $added[] = $permissionName;
                    }
                }
                
                if (!empty($added)) {
                    $fixed++;
                    $this->info("✓ Fixed: {$company->name} ({$company->email}) - Added: " . implode(', ', $added));
                }
            }
            
            $this->info("\n✅ Fixed {$fixed} companies");
        } else {
            // Interactive mode - ask for email
            $email = $this->ask('Enter company email:');
            
            $company = User::where('email', $email)->where('type', 'company')->first();
            
            if (!$company) {
                $this->error("Company not found!");
                return 1;
            }
            
            $plan = $company->plan;
            if (!$plan || !$plan->enable_coins) {
                $this->error("Company does not have a coins-enabled plan!");
                return 1;
            }
            
            $added = [];
            foreach ($coinsPermissions as $permissionName) {
                if (!$company->hasPermissionTo($permissionName)) {
                    $company->givePermissionTo($permissionName);
                    $added[] = $permissionName;
                    $this->info("✓ Added permission: {$permissionName}");
                } else {
                    $this->line("  - Permission already exists: {$permissionName}");
                }
            }
            
            if (empty($added)) {
                $this->info("✅ All permissions already exist!");
            } else {
                $this->info("✅ Fixed successfully!");
            }
        }
        
        return 0;
    }
}
