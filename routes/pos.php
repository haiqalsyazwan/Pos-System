<?php

use App\Http\Controllers\Pos\CatalogController;
use App\Http\Controllers\Pos\CheckoutController;
use App\Http\Controllers\Pos\CheckoutCustomerController;
use App\Http\Controllers\Pos\OperationsController;
use App\Http\Controllers\Pos\PurchaseController;
use App\Http\Controllers\Pos\RecipeController;
use App\Http\Controllers\Pos\ShiftController;
use App\Http\Controllers\Pos\StaffController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'verified'])->group(function (): void {
    Route::get('dashboard', [OperationsController::class, 'dashboard'])->middleware('can:view dashboard')->name('dashboard');

    Route::name('pos.')->group(function (): void {
        Route::get('checkout', [CheckoutController::class, 'index'])
            ->middleware(['can:create sales', 'can:create payments', 'can:view products'])->name('checkout');
        Route::post('checkout', [CheckoutController::class, 'store'])->name('checkout.store');
        Route::get('product-images/{product}', [CatalogController::class, 'image'])
            ->middleware('can:view products')->name('products.image');
        Route::middleware(['can:create sales', 'can:create payments', 'can:view customers'])->group(function (): void {
            Route::get('checkout/customers', [CheckoutCustomerController::class, 'index'])->name('checkout.customers');
            Route::get('checkout/customers/{customer}', [CheckoutCustomerController::class, 'show'])
                ->whereNumber('customer')->name('checkout.customers.show');
        });

        Route::get('sales', [OperationsController::class, 'sales'])->middleware('can:view sales')->name('sales');
        Route::get('sales/{sale}', [OperationsController::class, 'sale'])->name('sales.show');
        Route::post('sales/{sale}/refund', [CheckoutController::class, 'reverse'])->defaults('action', 'refund')->name('sales.refund');
        Route::post('sales/{sale}/cancel', [CheckoutController::class, 'reverse'])->defaults('action', 'cancel')->name('sales.cancel');
        Route::get('payments', [OperationsController::class, 'payments'])->middleware('can:view payments')->name('payments');
        Route::patch('payments/{payment}', [OperationsController::class, 'updatePayment'])->middleware('can:manage payments')->name('payments.update');

        Route::get('shifts', [ShiftController::class, 'index'])->middleware('can:view cashier shifts')->name('shifts');
        Route::post('shifts', [ShiftController::class, 'store'])->name('shifts.store');
        Route::post('shifts/{shift}/close', [ShiftController::class, 'close'])->name('shifts.close');

        Route::get('catalog/products/{product}/recipe', [RecipeController::class, 'edit'])
            ->middleware(['can:edit products', 'can:view inventory'])->name('products.recipe');
        Route::put('catalog/products/{product}/recipe', [RecipeController::class, 'update'])
            ->middleware(['can:edit products', 'can:view inventory'])->name('products.recipe.update');

        Route::get('inventory', [OperationsController::class, 'inventory'])->middleware('can:view inventory')->name('inventory');
        Route::post('inventory/{product}/adjust', [OperationsController::class, 'adjust'])->middleware('can:adjust inventory')->name('inventory.adjust');
        Route::post('inventory/{product}/waste', [OperationsController::class, 'adjust'])->defaults('adjustment', 'waste')
            ->middleware('can:adjust inventory')->name('inventory.waste');

        Route::get('purchases', [PurchaseController::class, 'index'])->middleware('can:view purchases')->name('purchases');
        Route::get('purchases/create', [PurchaseController::class, 'create'])->middleware('can:create purchases')->name('purchases.create');
        Route::post('purchases', [PurchaseController::class, 'store'])->middleware('can:create purchases')->name('purchases.store');
        Route::get('purchases/{purchase}', [PurchaseController::class, 'show'])->middleware('can:view purchases')->name('purchases.show');
        Route::put('purchases/{purchase}', [PurchaseController::class, 'update'])->middleware('can:edit purchases')->name('purchases.update');
        Route::delete('purchases/{purchase}', [PurchaseController::class, 'destroy'])->middleware('can:delete purchases')->name('purchases.destroy');
        Route::post('purchases/{purchase}/receive', [PurchaseController::class, 'receive'])->middleware('can:receive purchases')->name('purchases.receive');
        Route::get('catalog/suppliers/{supplier}/purchases', [PurchaseController::class, 'supplierHistory'])
            ->whereNumber('supplier')->middleware(['can:view suppliers', 'can:view purchases'])->name('suppliers.purchases');

        Route::get('reports', [OperationsController::class, 'reports'])->middleware('can:view reports')->name('reports');
        Route::get('reports/products', [OperationsController::class, 'productSales'])->middleware('can:view reports')->name('reports.products');
        Route::get('reports/products/export', [OperationsController::class, 'exportProductSales'])
            ->middleware(['can:view reports', 'can:export reports'])->name('reports.products.export');
        Route::get('reports/export', [OperationsController::class, 'export'])->middleware('can:export reports')->name('reports.export');

        Route::get('staff/users', [StaffController::class, 'users'])->middleware('can:view users')->name('users');
        Route::post('staff/users', [StaffController::class, 'createUser'])->middleware('can:create users')->name('users.store');
        Route::put('staff/users/{staff}', [StaffController::class, 'updateUser'])->middleware('can:edit users')->name('users.update');
        Route::delete('staff/users/{staff}', [StaffController::class, 'deleteUser'])->middleware('can:delete users')->name('users.destroy');
        Route::get('staff/roles', [StaffController::class, 'roles'])->middleware('can:view roles')->name('roles');
        Route::post('staff/roles', [StaffController::class, 'saveRole'])->middleware('can:create roles')->name('roles.store');
        Route::put('staff/roles/{role}', [StaffController::class, 'saveRole'])->middleware('can:edit roles')->name('roles.update');
        Route::delete('staff/roles/{role}', [StaffController::class, 'deleteRole'])->middleware('can:delete roles')->name('roles.destroy');

        Route::prefix('catalog/{resource}')->where(['resource' => 'products|categories|customers|suppliers|registers'])->group(function (): void {
            Route::get('/', [CatalogController::class, 'index'])->name('catalog');
            Route::post('/', [CatalogController::class, 'store'])->name('catalog.store');
            Route::put('{id}', [CatalogController::class, 'update'])->whereNumber('id')->name('catalog.update');
            Route::delete('{id}', [CatalogController::class, 'destroy'])->whereNumber('id')->name('catalog.destroy');
        });
    });
});
