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
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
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

test('product pictures can be uploaded, displayed in checkout, replaced, and removed', function () {
    Storage::fake('local');
    $picture = static fn (string $name) => UploadedFile::fake()->createWithContent($name, base64_decode(
        'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+pOGQAAAAASUVORK5CYII='
    ));
    $data = [
        'name' => 'Banana Bread', 'sku' => 'FOOD-01', 'category_id' => $this->product->category_id,
        'is_active' => true, 'cost_price' => '1.00', 'selling_price' => '3.50', 'minimum_stock' => 2,
    ];
    $this->actingAs($this->manager)->post('/catalog/products', [...$data, 'image' => $picture('food.png')])
        ->assertSessionHasNoErrors()->assertRedirect('/catalog/products');
    $product = Product::query()->where('sku', 'FOOD-01')->sole();
    $firstPath = $product->image_path;
    $firstUrl = $product->image_url;
    Storage::disk('local')->assertExists($firstPath);

    $this->actingAs($this->cashier)->get('/catalog/products')->assertInertia(fn (Assert $page) => $page
        ->component('pos/catalog')->where('records.data.0.image_url', $firstUrl)->missing('records.data.0.image_path'));
    $this->get('/checkout')->assertInertia(fn (Assert $page) => $page
        ->component('pos/checkout')->where('products.1.image_url', $firstUrl));
    $this->get($firstUrl)->assertOk()->assertHeader('Content-Type', 'image/png');
    $this->post('/catalog/products', [...$data, 'image' => $picture('unauthorized.png')])->assertForbidden();

    $this->actingAs($this->manager)->post("/catalog/products/{$product->id}", [
        ...$data, '_method' => 'PUT', 'image' => $picture('replacement.png'),
    ])->assertSessionHasNoErrors();
    $product->refresh();
    expect($product->image_url)->not->toBe($firstUrl);
    Storage::disk('local')->assertMissing($firstPath)->assertExists($product->image_path);

    $replacementPath = $product->image_path;
    $this->put("/catalog/products/{$product->id}", [
        ...$data, 'image' => UploadedFile::fake()->createWithContent('notes.txt', 'not a photo'),
    ])->assertSessionHasErrors('image');
    Storage::disk('local')->assertExists($replacementPath);

    $rejectedUpload = new UploadedFile(base_path('tests/Fixtures/product-picture.webp'), 'large.webp', 'image/webp', UPLOAD_ERR_INI_SIZE, true);
    $this->post("/catalog/products/{$product->id}", [
        ...$data, '_method' => 'PUT', 'image' => $rejectedUpload,
    ])->assertSessionHasErrors([
        'image' => 'The server could not receive the picture. Try uploading a smaller JPEG, PNG, or WebP image.',
    ]);
    Storage::disk('local')->assertExists($replacementPath);

    $this->put("/catalog/products/{$product->id}", [...$data, 'remove_image' => true])->assertSessionHasNoErrors();
    Storage::disk('local')->assertMissing($replacementPath);
    expect($product->fresh()->image_url)->toBeNull();
    $this->get($firstUrl)->assertNotFound();
});

test('product pictures submitted as JSON are validated and stored without PHP file uploads', function () {
    Storage::fake('local');
    $data = [
        'name' => 'Chocolate Cake', 'sku' => 'FOOD-JSON', 'category_id' => $this->product->category_id,
        'is_active' => true, 'cost_price' => '2.00', 'selling_price' => '5.00', 'minimum_stock' => 1,
    ];

    $this->actingAs($this->manager)->postJson('/catalog/products', [
        ...$data, 'image_data' => base64_encode('not a picture'),
    ])->assertUnprocessable()->assertJsonValidationErrors('image_data');
    Storage::disk('local')->assertDirectoryEmpty('product-images');

    $this->postJson('/catalog/products', [
        ...$data, 'image_data' => base64_encode(file_get_contents(base_path('tests/Fixtures/product-picture.webp'))),
    ])->assertRedirect('/catalog/products');

    $product = Product::query()->where('sku', 'FOOD-JSON')->sole();
    Storage::disk('local')->assertExists($product->image_path);
    $this->get($product->image_url)->assertOk()->assertHeader('Content-Type', 'image/webp');

    $this->putJson("/catalog/products/{$product->id}", [
        ...$data, 'image_data' => base64_encode(file_get_contents(base_path('tests/Fixtures/product-picture-replacement.webp'))),
    ])->assertRedirect();

    Storage::disk('local')->assertMissing($product->image_path)->assertExists($product->fresh()->image_path);
});

test('product form saves fields and pictures on create and method-spoofed update', function () {
    Storage::fake('local');
    $data = [
        'name' => 'Nasi Lemak', 'sku' => 'NASI-001', 'category_id' => (string) $this->product->category_id,
        'is_active' => '1', 'cost_price' => '3.00', 'selling_price' => '5.00', 'minimum_stock' => '10',
        'image_data' => base64_encode(file_get_contents(base_path('tests/Fixtures/product-picture.webp'))),
    ];

    $this->actingAs($this->manager)->post('/catalog/products', $data)
        ->assertSessionHasNoErrors()->assertRedirect('/catalog/products');
    $product = Product::query()->where('sku', 'NASI-001')->sole();
    Storage::disk('local')->assertExists($product->image_path);

    $this->from('/catalog/products')->post("/catalog/products/{$product->id}", [
        ...$data, '_method' => 'PUT', 'selling_price' => '6.00',
        'image_data' => base64_encode(file_get_contents(base_path('tests/Fixtures/product-picture-replacement.webp'))),
    ])->assertSessionHasNoErrors()->assertRedirect('/catalog/products');

    $updated = $product->fresh();
    expect($updated->selling_price)->toBe('6.00');
    Storage::disk('local')->assertMissing($product->image_path)->assertExists($updated->image_path);

    $this->post('/catalog/products')->assertSessionHasErrors('product')->assertSessionDoesntHaveErrors(['name', 'sku']);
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

test('partial deliveries track outstanding quantities and are recorded once in supplier order history', function () {
    $supplier = Supplier::query()->create(['name' => 'Daily Goods']);
    $other = Supplier::query()->create(['name' => 'Another Supplier']);
    $secondProduct = Product::query()->create([
        'category_id' => $this->product->category_id,
        'sku' => 'FOOD-02',
        'name' => 'Banana Bread',
        'selling_price' => '4.00',
    ]);
    $data = [
        'supplier_id' => $supplier->id,
        'purchase_date' => today()->toDateString(),
        'items' => [
            ['product_id' => $this->product->id, 'quantity' => 8, 'unit_cost' => '1.10'],
            ['product_id' => $secondProduct->id, 'quantity' => 4, 'unit_cost' => '2.00'],
        ],
    ];
    $this->actingAs($this->manager)->post('/purchases', $data)->assertSessionHasNoErrors();
    $purchase = Purchase::query()->sole();
    $this->post('/purchases', [...$data, 'supplier_id' => $other->id])->assertSessionHasNoErrors();
    [$first, $second] = $purchase->items()->orderBy('product_id')->pluck('id')->all();
    $foreign = Purchase::query()->where('supplier_id', $other->id)->sole()->items()->firstOrFail()->id;
    $show = "/purchases/{$purchase->id}";
    $receive = "{$show}/receive";
    $history = "/catalog/suppliers/{$supplier->id}/purchases";
    $delivery = ['id' => $first, 'quantity' => 3, 'expected_received' => 0];

    $this->post($receive, ['items' => []])->assertSessionHasErrors('items');
    $this->post($receive, ['items' => [['id' => $foreign, 'quantity' => 1, 'expected_received' => 0]]])->assertSessionHasErrors('items');
    $this->post($receive, ['items' => [
        $delivery,
        ['id' => $second, 'quantity' => 5, 'expected_received' => 0],
    ]])->assertSessionHasErrors('items');
    expect($this->product->fresh()->stock_quantity)->toBe(5)
        ->and($purchase->fresh()->status)->toBe('pending')
        ->and($purchase->receipts()->count())->toBe(0);

    $this->post($receive, ['items' => [$delivery]])->assertSessionHasNoErrors();
    $this->post($receive, ['items' => [$delivery]])->assertSessionHasErrors('items');
    $this->post($receive)->assertSessionHasErrors('purchase');
    $this->put($show, $data)->assertSessionHasErrors('purchase');
    $this->actingAs($this->admin)->delete($show)->assertSessionHasErrors('purchase');

    expect($this->product->fresh()->stock_quantity)->toBe(8)
        ->and($secondProduct->fresh()->stock_quantity)->toBe(0)
        ->and($purchase->receipts()->count())->toBe(1);
    $this->get($history)->assertInertia(fn (Assert $page) => $page
        ->component('pos/purchases')
        ->where('supplier.id', $supplier->id)
        ->has('purchases.data', 1)
        ->where('purchases.data.0.status', 'partially received')
        ->where('purchases.data.0.ordered_units', 12)
        ->where('purchases.data.0.received_units', 3));
    $this->get($show)->assertInertia(fn (Assert $page) => $page
        ->component('pos/purchase')
        ->where('purchase.items.0.quantity_received', 3)
        ->where('receipts.data.0.quantity', 3)
        ->where('receipts.data.0.user.id', $this->manager->id));

    $this->actingAs($this->cashier)->get($history)->assertForbidden();
    $this->post($receive, ['items' => [$delivery]])->assertForbidden();
    $this->actingAs($this->manager)->post($receive, ['items' => [
        ['id' => $first, 'quantity' => 5, 'expected_received' => 3],
        ['id' => $second, 'quantity' => 4, 'expected_received' => 0],
    ]])->assertSessionHasNoErrors();

    expect($purchase->fresh()->status)->toBe('received')
        ->and($this->product->fresh()->stock_quantity)->toBe(13)
        ->and($secondProduct->fresh()->stock_quantity)->toBe(4)
        ->and($purchase->receipts()->count())->toBe(3);
});

test('recipe checkout deducts shared ingredients atomically and records waste without restocking prepared food on refund', function () {
    $manager = $this->actingAs($this->manager);
    $sku = 'RICE-RAW';
    $manager->post('/catalog/products', [
        'name' => 'Rice', 'sku' => $sku, 'category_id' => $this->product->category_id,
        'is_active' => true, 'ingredient_unit' => 'g', 'cost_price' => '0.01', 'selling_price' => '0.00', 'minimum_stock' => 100,
    ])->assertSessionHasNoErrors();
    $rice = Product::query()->where('sku', $sku)->sole();
    $eggs = Product::query()->create([
        'category_id' => $this->product->category_id, 'sku' => 'EGG-RAW', 'name' => 'Eggs',
        'ingredient_unit' => 'pc', 'stock_quantity' => 6, 'selling_price' => '0.00',
    ]);
    $meal = Product::query()->create([
        'category_id' => $this->product->category_id, 'sku' => 'NASI-01', 'name' => 'Nasi lemak',
        'selling_price' => '5.00',
    ]);
    $secondMeal = Product::query()->create([
        'category_id' => $this->product->category_id, 'sku' => 'RICE-BOWL', 'name' => 'Rice bowl',
        'selling_price' => '6.00',
    ]);

    $supplier = Supplier::query()->create(['name' => 'Rice supplier']);
    $this->post('/purchases', [
        'supplier_id' => $supplier->id, 'purchase_date' => today()->toDateString(),
        'items' => [['product_id' => $rice->id, 'quantity' => 500, 'unit_cost' => '0.01']],
    ])->assertSessionHasNoErrors();
    $purchase = Purchase::query()->sole();
    $this->post("/purchases/{$purchase->id}/receive")->assertSessionHasNoErrors();
    $this->post("/inventory/{$rice->id}/waste", ['quantity' => 50, 'reason' => 'Damaged bag'])->assertSessionHasNoErrors();
    $this->post("/inventory/{$rice->id}/waste", ['quantity' => 451, 'reason' => 'Exceeds stock'])->assertSessionHasErrors('stock');

    $recipe = "/catalog/products/{$meal->id}/recipe";
    $lines = ['ingredients' => [
        ['ingredient_id' => $rice->id, 'quantity' => 150],
        ['ingredient_id' => $eggs->id, 'quantity' => 1],
    ]];
    $this->put($recipe, ['ingredients' => [['ingredient_id' => $secondMeal->id, 'quantity' => 1]]])->assertSessionHasErrors('ingredients.0.ingredient_id');
    $this->put($recipe, $lines)->assertSessionHasNoErrors();
    $this->put("/catalog/products/{$secondMeal->id}/recipe", [
        'ingredients' => [['ingredient_id' => $rice->id, 'quantity' => 100]],
    ])->assertSessionHasNoErrors();

    $this->actingAs($this->cashier)->put($recipe, $lines)->assertForbidden();
    $this->post("/inventory/{$rice->id}/waste", ['quantity' => 1, 'reason' => 'Test'])->assertForbidden();
    $this->post('/shifts', ['register_id' => $this->register->id, 'opening_cash' => '0.00'])->assertSessionHasNoErrors();
    $shift = CashierShift::query()->sole();
    $this->get('/checkout')->assertInertia(fn (Assert $page) => $page
        ->has('products', 3)
        ->where('products.1.name', 'Nasi lemak')
        ->where('products.1.stock_quantity', 3)
        ->missing('products.1.recipe_ingredients'));

    $order = [
        'checkout_key' => (string) Str::uuid(), 'shift_id' => $shift->id, 'payment_method' => 'card', 'total_cents' => 2332,
        'items' => [
            ['product_id' => $meal->id, 'quantity' => 2, 'unit_cents' => 500],
            ['product_id' => $secondMeal->id, 'quantity' => 2, 'unit_cents' => 600],
        ],
    ];
    $this->post('/checkout', $order)->assertSessionHasErrors('items');
    expect(Sale::query()->count())->toBe(0)
        ->and($rice->fresh()->stock_quantity)->toBe(450);
    $order['items'][1]['quantity'] = 1;
    $order['total_cents'] = 1696;
    $this->post('/checkout', $order)->assertSessionHasNoErrors();
    $sale = Sale::query()->sole();
    $this->post('/checkout', $order)->assertRedirect("/sales/{$sale->id}");

    expect($rice->fresh()->stock_quantity)->toBe(50)
        ->and($eggs->fresh()->stock_quantity)->toBe(4)
        ->and($meal->fresh()->stock_quantity)->toBe(0)
        ->and(InventoryMovement::query()->where('type', 'ingredient usage')->count())->toBe(2)
        ->and(InventoryMovement::query()->where('type', 'waste')->sole()->notes)->toBe('Damaged bag');

    $this->actingAs($this->admin)->put($recipe, ['ingredients' => []])->assertSessionHasNoErrors();
    $this->post("/sales/{$sale->id}/refund", ['reason' => 'Order refunded'])->assertSessionHasNoErrors();
    expect($rice->fresh()->stock_quantity)->toBe(50)
        ->and($eggs->fresh()->stock_quantity)->toBe(4)
        ->and($meal->fresh()->stock_quantity)->toBe(0);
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

test('product sales rank net units and report original costs, discounts, reversals, and unknown historical margins', function () {
    $this->product->update(['cost_price' => '1.25']);
    $category = $this->product->category_id;
    $rice = Product::query()->create([
        'category_id' => $category, 'sku' => 'RICE-PROFIT', 'name' => 'Rice', 'ingredient_unit' => 'g',
        'cost_price' => '0.01', 'ingredient_cost' => '0.005500', 'stock_quantity' => 1000, 'selling_price' => '0.00',
    ]);
    $meal = Product::query()->create([
        'category_id' => $category, 'sku' => 'NASI-PROFIT', 'name' => 'Nasi lemak', 'selling_price' => '6.00',
    ]);
    $meal->recipeIngredients()->create(['ingredient_id' => $rice->id, 'quantity' => 150]);

    $this->actingAs($this->admin)->post('/shifts', ['register_id' => $this->register->id, 'opening_cash' => '0.00'])
        ->assertSessionHasNoErrors();
    $shift = CashierShift::query()->sole();
    $order = ['shift_id' => $shift->id, 'payment_method' => 'card'];
    $mealLine = ['product_id' => $meal->id, 'quantity' => 2, 'unit_cents' => 600];
    $regularLine = ['product_id' => $this->product->id, 'quantity' => 1, 'unit_cents' => 450];
    $key = (string) Str::uuid();
    $this->post('/checkout', [
        ...$order, 'checkout_key' => $key, 'items' => [$mealLine, $regularLine],
        'discount_cents' => 100, 'total_cents' => 1643,
    ])->assertSessionHasNoErrors();
    $original = Sale::query()->where('checkout_key', $key)->sole();
    expect($original->items()->where('product_id', $meal->id)->sole()->cost_at_sale)->toBe('1.65');
    $this->get("/sales/{$original->id}")->assertInertia(fn (Assert $page) => $page->missing('sale.items.0.cost_at_sale'));

    $reversalKey = (string) Str::uuid();
    $this->post('/checkout', [
        ...$order, 'checkout_key' => $reversalKey, 'items' => [[...$mealLine, 'quantity' => 1], $regularLine],
        'total_cents' => 1113,
    ])->assertSessionHasNoErrors();
    $reversed = Sale::query()->where('checkout_key', $reversalKey)->sole();
    $this->post("/sales/{$reversed->id}/refund", ['reason' => 'Refunded after preparation'])->assertSessionHasNoErrors();

    $rice->update(['ingredient_cost' => '0.020000']);
    $meal->recipeIngredients()->update(['quantity' => 300]);
    $this->product->update(['cost_price' => '4.00']);

    $legacy = Product::query()->create([
        'category_id' => $category, 'sku' => 'LEGACY-SALE', 'name' => 'Legacy pastry',
        'selling_price' => '2.00', 'cost_price' => '1.00',
    ]);
    $oldSale = Sale::query()->create(['invoice_number' => 'LEGACY-PROFIT', 'user_id' => $this->admin->id, 'status' => 'completed']);
    $oldSale->forceFill(['created_at' => today()->subDay()->addHours(9)])->save();
    $oldSale->items()->create([
        'product_id' => $legacy->id, 'quantity' => 4, 'unit_price' => '2.00', 'subtotal' => '8.00',
    ]);

    $today = today()->toDateString();
    $range = "?from={$today}&to={$today}";
    $this->actingAs($this->manager)->get("/reports/products{$range}")->assertInertia(fn (Assert $page) => $page
        ->component('pos/product-sales')
        ->has('products.data', 2)
        ->where('products.data.0.name', 'Nasi lemak')
        ->where('products.data.0.units', 2)
        ->where('products.data.0.reversed_units', 1)
        ->where('products.data.0.revenue_cents', 1128)
        ->where('products.data.0.cost_cents', 248)
        ->where('products.data.0.profit_cents', 880)
        ->where('products.data.1.units', 1)
        ->where('products.data.1.revenue_cents', 422)
        ->where('products.data.1.cost_cents', 125)
        ->where('products.data.1.profit_cents', 297));

    $yesterday = today()->subDay()->toDateString();
    $this->get("/reports/products?from={$yesterday}&to={$yesterday}")->assertInertia(fn (Assert $page) => $page
        ->has('products.data', 1)
        ->where('products.data.0.units', 4)
        ->where('products.data.0.revenue_cents', 800)
        ->where('products.data.0.cost_cents', null)
        ->where('products.data.0.profit_cents', null));
    $export = $this->get("/reports/products/export{$range}")->assertOk()->assertDownload();
    expect($export->streamedContent())->toContain('NASI-PROFIT,2,1,11.28,2.48,8.80');

    $this->actingAs($this->cashier)->get('/reports/products')->assertForbidden();
    $this->get('/reports/products/export')->assertForbidden();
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
