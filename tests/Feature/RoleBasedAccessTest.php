<?php

use App\Models\CashierShift;
use App\Models\Register;
use App\Models\Sale;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Auth\Access\AuthorizationException;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

beforeEach(function () {
    $this->seed(RolePermissionSeeder::class);
});

test('the web roles have the required permissions and reseeding repairs role grants', function () {
    $cashierRole = Role::findByName('Cashier', 'web');
    $cashierRole->givePermissionTo('adjust inventory');

    $this->seed(RolePermissionSeeder::class);

    $permissions = Permission::query()->where('guard_name', 'web')->pluck('name')->all();
    expect($permissions)->toHaveCount(49);
    expect(Role::query()->where('guard_name', 'web')->pluck('name')->all())
        ->toEqualCanonicalizing(['Admin', 'Manager', 'Cashier']);
    expect(Role::findByName('Admin', 'web')->permissions->pluck('name')->all())
        ->toEqualCanonicalizing($permissions);
    expect(Role::findByName('Manager', 'web')->permissions->pluck('name')->all())
        ->toEqualCanonicalizing([
            'view dashboard',
            'view categories', 'create categories', 'edit categories',
            'view products', 'create products', 'edit products',
            'view customers', 'create customers', 'edit customers',
            'view suppliers', 'create suppliers', 'edit suppliers',
            'view sales', 'view payments',
            'view purchases', 'create purchases', 'edit purchases', 'receive purchases',
            'view inventory', 'adjust inventory', 'view reports', 'export reports',
            'view registers', 'create registers', 'edit registers', 'view cashier shifts',
        ]);
    expect($cashierRole->fresh()->permissions->pluck('name')->all())
        ->toEqualCanonicalizing([
            'view dashboard', 'view products', 'view customers', 'create customers',
            'view sales', 'create sales', 'view payments', 'create payments',
            'view cashier shifts', 'open cashier shifts', 'close cashier shifts',
        ]);
});

test('policies and list queries enforce cashier ownership', function () {
    $cashier = User::factory()->create()->assignRole('Cashier');
    $otherCashier = User::factory()->create()->assignRole('Cashier');
    $manager = User::factory()->create()->assignRole('Manager');
    $admin = User::factory()->create()->assignRole('Admin');

    $register = Register::query()->create(['name' => 'Front counter', 'code' => 'FRONT']);
    $sale = $cashier->sales()->create(['invoice_number' => 'SALE-1']);
    $otherSale = $otherCashier->sales()->create(['invoice_number' => 'SALE-2']);
    $shift = $cashier->cashierShifts()->create(['register_id' => $register->id, 'opened_at' => now()]);
    $otherShift = $otherCashier->cashierShifts()->create(['register_id' => $register->id, 'opened_at' => now()]);

    expect(Sale::query()->visibleTo($cashier)->pluck('id')->all())->toBe([$sale->id]);
    expect(CashierShift::query()->visibleTo($cashier)->pluck('id')->all())->toBe([$shift->id]);
    expect($cashier->can('view', $sale))->toBeTrue();
    expect($cashier->can('view', $otherSale))->toBeFalse();
    expect($cashier->can('view', $shift))->toBeTrue();
    expect($cashier->can('view', $otherShift))->toBeFalse();
    expect($cashier->can('create', Sale::class))->toBeTrue();
    expect($cashier->can('create', CashierShift::class))->toBeTrue();
    expect($cashier->can('close', $shift))->toBeTrue();
    expect($cashier->can('close', $otherShift))->toBeFalse();
    expect($cashier->can('cancel', $sale))->toBeFalse();
    expect($cashier->can('refund', $sale))->toBeFalse();
    expect($cashier->can('delete', $sale))->toBeFalse();

    $cashier->givePermissionTo('refund sales');
    expect($cashier->can('refund', $sale))->toBeTrue();
    expect($cashier->can('refund', $otherSale))->toBeFalse();

    expect(Sale::query()->visibleTo($manager)->count())->toBe(2);
    expect(CashierShift::query()->visibleTo($manager)->count())->toBe(2);
    expect($manager->can('view', $otherSale))->toBeTrue();
    expect($manager->can('view', $otherShift))->toBeTrue();
    expect($manager->can('close', $otherShift))->toBeFalse();
    expect($manager->can('cancel', $otherSale))->toBeFalse();
    expect($admin->can('refund', $otherSale))->toBeTrue();
    expect($admin->can('close', $otherShift))->toBeTrue();
});

test('users without list permission cannot query cashier records', function (string $model) {
    $user = User::factory()->create();

    expect(fn () => $model::query()->visibleTo($user)->get())
        ->toThrow(AuthorizationException::class);
})->with([Sale::class, CashierShift::class]);
