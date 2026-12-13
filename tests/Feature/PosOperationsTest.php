<?php

use App\Models\CashierShift;
use App\Models\Category;
use App\Models\Customer;
use App\Models\InventoryMovement;
use App\Models\Payment;
use App\Models\Product;
use App\Models\Purchase;
use App\Models\Register;
use App\Models\Sale;
use App\Models\Supplier;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Role;

beforeEach(function () {
    $this->seed(RolePermissionSeeder::class);
    config(['pos.tax_basis_points' => 600]);
    $this->cashier = User::factory()->create()->assignRole('Cashier');
    $this->manager = User::factory()->create()->assignRole('Manager');
    $this->admin = User::factory()->create()->assignRole('Admin');
    $category = Category::query()->create(['name' => 'Coffee']);
    $this->product = Product::query()->create([
        'category_id' => $category->id,
        'sku' => 'COF-01',
        'name' => 'Flat White',
        'selling_price' => '4.50',
        'stock_quantity' => 5,
    ]);
    $this->register = Register::query()->create(['code' => 'TILL-01', 'name' => 'Main Counter']);
});

test('cash checkout records change, a receipt and stock exactly once even when resubmitted', function () {
    $this->actingAs($this->cashier)->post('/shifts', [
        'register_id' => $this->register->id, 'opening_cash' => '100.00', 'go_to_checkout' => true,
    ])->assertRedirect('/checkout');
    $shift = CashierShift::query()->sole();
    $customer = Customer::query()->create(['name' => 'Sam', 'customer_code' => 'C-01', 'phone' => '(202) 555-0105']);
    $order = [
        'checkout_key' => (string) Str::uuid(),
        'shift_id' => $shift->id,
        'customer_id' => $customer->id,
        'items' => [['product_id' => $this->product->id, 'quantity' => 2, 'unit_cents' => 450]],
        'total_cents' => 954,
        'payment_method' => 'cash',
        'tendered_cents' => 1000,
    ];
    $this->post('/checkout', $order)->assertSessionHasNoErrors()->assertRedirect();
    $sale = Sale::query()->sole();
    $this->get("/sales/{$sale->id}")->assertOk();
    $this->post('/checkout', $order)->assertRedirect("/sales/{$sale->id}");
    $this->post('/checkout', [...$order, 'tendered_cents' => 2000])->assertSessionHasErrors('checkout_key');
    expect($sale->total_amount)->toBe('9.54');
    expect($sale->customer_id)->toBe($customer->id);
    expect($sale->items()->sole()->product_name)->toBe('Flat White');
    expect(Payment::query()->sole()->change_given)->toBe('0.46');
    expect(InventoryMovement::query()->sole()->quantity)->toBe(-2);
    expect($this->product->fresh()->stock_quantity)->toBe(3);
    $this->post("/shifts/{$shift->id}/close", ['closing_cash' => '109.00'])->assertSessionHasNoErrors();
    expect($shift->fresh()->expected_cash)->toBe('109.54');
    expect($shift->fresh()->cash_difference)->toBe('-0.54');

    $otherCashier = User::factory()->create()->assignRole('Cashier');
    $this->actingAs($otherCashier)->get("/sales/{$sale->id}")->assertForbidden();
    $this->actingAs($this->manager)->get("/sales/{$sale->id}")->assertOk();
});

test('checkout searches active customers by phone format, partial digits, or name and enforces access', function () {
    $customer = Customer::query()->create([
        'customer_code' => 'CUSTOMER-1', 'name' => 'Taylor Reed', 'phone' => '+1 (202) 555-0102',
        'email' => 'taylor@example.test', 'address' => 'Private address',
    ]);
    Customer::query()->create([
        'customer_code' => 'CUSTOMER-2', 'name' => 'Inactive customer', 'phone' => '12025550102', 'is_active' => false,
    ]);
    $url = '/checkout/customers';

    $this->getJson($url.'?q=0102')->assertUnauthorized();
    $this->actingAs($this->manager)->getJson($url.'?q=0102')->assertForbidden();
    $this->actingAs($this->cashier);

    $contact = ['id' => $customer->id, 'name' => 'Taylor Reed', 'phone' => '+1 (202) 555-0102', 'email' => 'taylor@example.test'];
    $this->getJson($url.'?q='.urlencode('1 202-555.0102'))->assertOk()->assertExactJson([$contact]);
    $this->getJson($url.'?q=0102')->assertOk()->assertExactJson([$contact]);
    $this->getJson($url.'?q=taylor')->assertOk()->assertExactJson([$contact]);
    $this->getJson($url.'?q=01')->assertOk()->assertExactJson([]);
    $this->getJson($url.'/'.$customer->id)->assertOk()->assertExactJson($contact);

    $customer->update(['phone' => '(202) 555-0179']);
    $this->getJson($url.'?q=0102')->assertOk()->assertExactJson([]);
    $this->getJson($url.'?q=0179')->assertOk()->assertJsonPath('0.id', $customer->id);
});

test('checkout rejects stale prices and quantities without charging or deducting stock', function () {
    $shift = CashierShift::query()->create([
        'register_id' => $this->register->id, 'user_id' => $this->cashier->id, 'opened_at' => now(),
    ]);
    $order = [
        'checkout_key' => (string) Str::uuid(), 'shift_id' => $shift->id, 'total_cents' => 477, 'payment_method' => 'card',
        'items' => [['product_id' => $this->product->id, 'quantity' => 1, 'unit_cents' => 400]],
    ];

    $this->actingAs($this->cashier)->post('/checkout', $order)->assertSessionHasErrors('items');
    $order['items'][0]['unit_cents'] = 450;
    $order['items'][0]['quantity'] = 6;
    $this->post('/checkout', $order)->assertSessionHasErrors('items');
    expect(Sale::query()->count())->toBe(0);
    expect(Payment::query()->count())->toBe(0);
    expect(InventoryMovement::query()->count())->toBe(0);
    expect($this->product->fresh()->stock_quantity)->toBe(5);
});

test('an authorized refund restores stock and records a negative payment once', function () {
    $shift = CashierShift::query()->create([
        'register_id' => $this->register->id, 'user_id' => $this->cashier->id, 'opened_at' => now(),
    ]);
    $this->actingAs($this->cashier)->post('/checkout', [
        'checkout_key' => (string) Str::uuid(), 'shift_id' => $shift->id, 'total_cents' => 477, 'payment_method' => 'card',
        'items' => [['product_id' => $this->product->id, 'quantity' => 1, 'unit_cents' => 450]],
    ])->assertSessionHasNoErrors();
    $sale = Sale::query()->sole();
    $route = "/sales/{$sale->id}/refund";

    $this->post($route, ['reason' => 'Returned'])->assertForbidden();
    $this->actingAs($this->admin)->post($route, ['reason' => 'Returned'])->assertSessionHasNoErrors();
    $this->post($route, ['reason' => 'Retry'])->assertSessionHasErrors('sale');
    expect($sale->fresh()->status)->toBe('refunded');
    expect(Payment::query()->where('status', 'refunded')->sole()->amount)->toBe('-4.77');
    expect($this->product->fresh()->stock_quantity)->toBe(5);
});

test('a manager receives a purchase once and cashiers cannot change stock or prices', function () {
    $supplier = Supplier::query()->create(['name' => 'Supplier']);
    $this->actingAs($this->manager)->post('/purchases', [
        'supplier_id' => $supplier->id,
        'purchase_date' => today()->toDateString(),
        'items' => [['product_id' => $this->product->id, 'quantity' => 8, 'unit_cost' => '1.10']],
    ])->assertSessionHasNoErrors();
    $purchase = Purchase::query()->sole();
    $this->post("/purchases/{$purchase->id}/receive")->assertSessionHasNoErrors();
    $this->post("/purchases/{$purchase->id}/receive")->assertSessionHasErrors('purchase');
    expect($purchase->fresh()->status)->toBe('received');
    expect($this->product->fresh()->stock_quantity)->toBe(13);

    $this->actingAs($this->cashier)->post("/inventory/{$this->product->id}/adjust", ['quantity' => 10])->assertForbidden();
    $this->put("/catalog/products/{$this->product->id}", ['selling_price' => 0])->assertForbidden();
    $this->get('/reports/export')->assertForbidden();
});

test('staff administration cannot assign a custom role with privileges the operator does not have', function () {
    $custom = Role::create(['name' => 'Onboarding', 'guard_name' => 'web']);
    $custom->givePermissionTo(['view users', 'create users', 'edit users']);
    $operator = User::factory()->create()->assignRole($custom);
    $adminRole = Role::findByName('Admin', 'web');

    $data = ['name' => 'New Staff', 'email' => 'new@example.test', 'password' => 'pos-staff-password', 'role_id' => $adminRole->id];
    $this->actingAs($operator)->post('/staff/users', $data)->assertForbidden();
    $this->actingAs($this->admin)->post('/staff/users', $data)->assertSessionHasNoErrors();
    $newAdmin = User::query()->where('email', $data['email'])->sole();
    expect($newAdmin->hasRole('Admin'))->toBeTrue();
    $this->actingAs($operator)->put("/staff/users/{$newAdmin->id}", [
        'name' => 'New Staff', 'email' => $data['email'], 'role_id' => $custom->id,
    ])->assertForbidden();
});

test('the administrator can load the operational pages and export a CSV', function () {
    $this->actingAs($this->admin);
    foreach (['/dashboard', '/checkout', '/sales', '/payments', '/shifts', '/inventory', '/purchases',
        '/purchases/create', '/catalog/products', '/catalog/categories', '/catalog/suppliers', '/catalog/customers',
        '/catalog/registers', '/reports', '/staff/users', '/staff/roles'] as $url) {
        $this->get($url)->assertOk();
    }
    $this->get('/reports/export')->assertOk()->assertDownload();
});

test('only an authorized operator can discount an order and tax is calculated after the discount', function () {
    $shift = CashierShift::query()->create([
        'register_id' => $this->register->id, 'user_id' => $this->cashier->id, 'opened_at' => now(),
    ]);
    $order = [
        'checkout_key' => (string) Str::uuid(), 'shift_id' => (string) $shift->id,
        'total_cents' => '371', 'discount_cents' => '100', 'payment_method' => 'card',
        'items' => [['product_id' => (string) $this->product->id, 'quantity' => '1', 'unit_cents' => '450']],
    ];

    $this->actingAs($this->cashier)->post('/checkout', $order)->assertForbidden();
    $this->cashier->givePermissionTo('manage payments');
    $this->post('/checkout', $order)->assertSessionHasNoErrors();
    $sale = Sale::query()->sole();
    expect($sale->discount_amount)->toBe('1.00');
    expect($sale->tax_amount)->toBe('0.21');
    expect($sale->total_amount)->toBe('3.71');
});

test('records linked to purchase history cannot be deleted', function () {
    $supplier = Supplier::query()->create(['name' => 'Supplier']);
    $this->actingAs($this->admin)->post('/purchases', [
        'supplier_id' => $supplier->id,
        'purchase_date' => today()->toDateString(),
        'items' => [['product_id' => $this->product->id, 'quantity' => 3, 'unit_cost' => '1.10']],
    ])->assertSessionHasNoErrors();
    $this->delete("/catalog/products/{$this->product->id}")->assertSessionHasErrors('record');
    expect($this->product->fresh())->not->toBeNull();
});
