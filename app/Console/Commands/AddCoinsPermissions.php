<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;

class AddCoinsPermissions extends Command
{
    protected $signature = 'coins:add-permissions {email}';
    protected $description = 'Add coins permissions to a company user';

    public function handle()
    {
        $email = $this->argument('email');
        $user = User::where('email', $email)->where('type', 'company')->first();

        if (!$user) {
            $this->error("الشركة بالبريد الإلكتروني '{$email}' غير موجودة!");
            return 1;
        }

        $coinsPermissions = ['manage-coins', 'view-coins', 'purchase-coins'];
        
        foreach ($coinsPermissions as $permissionName) {
            if (!$user->hasPermissionTo($permissionName)) {
                $user->givePermissionTo($permissionName);
                $this->info("✓ تم إضافة صلاحية: {$permissionName}");
            } else {
                $this->line("  - الصلاحية موجودة بالفعل: {$permissionName}");
            }
        }

        $this->info("✅ تم بنجاح!");
        return 0;
    }
}
