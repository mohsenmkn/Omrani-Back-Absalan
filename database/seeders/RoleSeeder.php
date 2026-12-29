<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

class RoleSeeder extends Seeder
{
    public function run(): void
    {
        // پاکسازی کش برای اطمینان از اعمال تغییرات
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $guard = config('rbac.guard', 'web');
        $allPermissions = Permission::where('guard_name', $guard)->get();

        // 1. نقش Super Admin (دسترسی به همه چیز)
        $superAdmin = Role::firstOrCreate(['name' => 'super-admin', 'guard_name' => $guard]);
        $superAdmin->syncPermissions($allPermissions);


        $this->command->info('✅ نقش‌ها و دسترسی‌ها با موفقیت به‌روزرسانی شدند.');
    }
}
