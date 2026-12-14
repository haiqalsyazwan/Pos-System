<?php

use App\Models\Product;
use Database\Seeders\CafeCatalogSeeder;

test('cafe seeding creates the menu without photos, staff or transactions and preserves existing products', function () {
    $this->seed();
    $this->assertDatabaseCount('categories', 6);
    $this->assertDatabaseCount('products', 30);
    $this->assertDatabaseHas('products', ['name' => 'Nasi Lemak', 'sku' => 'NASI-001', 'image_path' => null, 'stock_quantity' => 0]);
    $this->assertDatabaseCount('users', 0);
    $this->assertDatabaseCount('suppliers', 0);
    $this->assertDatabaseCount('customers', 0);
    $this->assertDatabaseCount('sales', 0);
    $this->assertDatabaseCount('payments', 0);
    $this->assertDatabaseCount('purchases', 0);
    $this->assertDatabaseCount('cashier_shifts', 0);
    $this->assertDatabaseCount('inventory_movements', 0);

    $product = Product::query()->where('sku', 'NASI-001')->sole();
    $product->update(['selling_price' => '10.50', 'stock_quantity' => 15, 'sku' => 'NASI-SPECIAL']);
    $this->seed(CafeCatalogSeeder::class);
    $this->assertDatabaseCount('products', 30);
    $this->assertDatabaseHas('products', [
        'id' => $product->id, 'sku' => 'NASI-SPECIAL', 'selling_price' => '10.50', 'stock_quantity' => 15,
    ]);
});
