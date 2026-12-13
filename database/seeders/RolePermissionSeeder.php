<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

class RolePermissionSeeder extends Seeder
{
    private const GUARD = 'web';

    private const PERMISSIONS = [
        'view dashboard',
        'view categories', 'create categories', 'edit categories', 'delete categories',
        'view products', 'create products', 'edit products', 'delete products',
        'view customers', 'create customers', 'edit customers', 'delete customers',
        'view suppliers', 'create suppliers', 'edit suppliers', 'delete suppliers',
        'view sales', 'create sales', 'cancel sales', 'refund sales',
        'view payments', 'create payments', 'manage payments',
        'view purchases', 'create purchases', 'edit purchases', 'delete purchases', 'receive purchases',
        'view inventory', 'adjust inventory',
        'view reports', 'export reports',
        'view registers', 'create registers', 'edit registers', 'delete registers',
        'view cashier shifts', 'open cashier shifts', 'close cashier shifts',
        'view users', 'create users', 'edit users', 'delete users',
        'view roles', 'create roles', 'edit roles', 'delete roles', 'manage permissions',
    ];

    private const MANAGER_PERMISSIONS = [
        'view dashboard',
        'view categories', 'create categories', 'edit categories',
        'view products', 'create products', 'edit products',
        'view customers', 'create customers', 'edit customers',
        'view suppliers', 'create suppliers', 'edit suppliers',
        'view sales',
        'view payments',
        'view purchases', 'create purchases', 'edit purchases', 'receive purchases',
        'view inventory', 'adjust inventory',
        'view reports', 'export reports',
        'view registers', 'create registers', 'edit registers',
        'view cashier shifts',
    ];

    private const CASHIER_PERMISSIONS = [
        'view dashboard',
        'view products',
        'view customers', 'create customers',
        'view sales', 'create sales',
        'view payments', 'create payments',
        'view cashier shifts', 'open cashier shifts', 'close cashier shifts',
    ];

    public function run(PermissionRegistrar $registrar): void
    {
        $registrar->forgetCachedPermissions();

        try {
            DB::transaction(function (): void {
                foreach (self::PERMISSIONS as $name) {
                    Permission::query()->firstOrCreate(['name' => $name, 'guard_name' => self::GUARD]);
                }

                $permissions = Permission::query()->where('guard_name', self::GUARD)->get()->toBase()->keyBy('name');

                $admin = Role::query()->firstOrCreate(['name' => 'Admin', 'guard_name' => self::GUARD]);
                $manager = Role::query()->firstOrCreate(['name' => 'Manager', 'guard_name' => self::GUARD]);
                $cashier = Role::query()->firstOrCreate(['name' => 'Cashier', 'guard_name' => self::GUARD]);

                $admin->syncPermissions($permissions->values()->all());
                $manager->syncPermissions($permissions->only(self::MANAGER_PERMISSIONS)->values()->all());
                $cashier->syncPermissions($permissions->only(self::CASHIER_PERMISSIONS)->values()->all());
            });
        } finally {
            $registrar->forgetCachedPermissions();
        }
    }
}
