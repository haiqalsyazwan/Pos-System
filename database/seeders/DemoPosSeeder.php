<?php

namespace Database\Seeders;

use App\Models\CashierShift;
use App\Models\Category;
use App\Models\Customer;
use App\Models\Product;
use App\Models\Register;
use App\Models\Supplier;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class DemoPosSeeder extends Seeder
{
    private const DEFAULT_DEMO_PASSWORD = 'CounterlineDemo2026!';

    private const STAFF_ACCOUNTS = [
        ['Demo Admin', 'admin@gmail.com', 'admin123', 'Admin'],
        ['Demo Manager', 'manager@gmail.com', 'manager123', 'Manager'],
        ['Demo Cashier', 'cashier@gmail.com', 'cashier123', 'Cashier'],
    ];

    private const PRODUCTS = [
        ['Flat White', 'COF-001', 'Coffee', '4.50', '1.25', 42, 'flat-white'],
        ['Iced Oat Latte', 'COF-002', 'Coffee', '5.75', '1.65', 32, 'oat-latte'],
        ['Butter Croissant', 'BAK-001', 'Bakery', '3.75', '1.20', 18, 'croissant'],
        ['Iced Matcha', 'DRK-001', 'Other drinks', '6.25', '1.80', 24, 'matcha'],
        ['Cold Brew', 'COF-003', 'Coffee', '5.25', '1.30', 21, 'cold-brew'],
        ['Chocolate Chunk Cookie', 'BAK-002', 'Bakery', '3.25', '0.95', 16, 'cookie'],
        ['Berry Granola Bowl', 'KIT-001', 'Kitchen', '8.50', '2.75', 12, 'granola'],
        ['Tomato & Basil Toast', 'KIT-002', 'Kitchen', '9.50', '3.15', 6, 'toast'],
    ];

    public function run(): void
    {
        if (! app()->environment('local') || ! config('pos.demo')) {
            throw new RuntimeException('Demo seeding requires a local environment and POS_DEMO=true.');
        }

        $password = config('pos.demo_password') ?? self::DEFAULT_DEMO_PASSWORD;

        if (! is_string($password) || strlen($password) < 12) {
            throw new RuntimeException('POS_DEMO_PASSWORD must be at least 12 characters when set.');
        }

        $this->call(RolePermissionSeeder::class);

        DB::transaction(function () use ($password): void {
            $admin = $this->seedAccount('Alex Morgan', 'demo@counterline.test', $password, 'Admin');

            foreach (self::STAFF_ACCOUNTS as [$name, $email, $staffPassword, $role]) {
                $this->seedAccount($name, $email, $staffPassword, $role);
            }

            $supplier = Supplier::query()->firstOrCreate(['name' => 'Juniper Provisions'], ['company_name' => 'Juniper Provisions Co.']);

            foreach (['Coffee', 'Bakery', 'Other drinks', 'Kitchen'] as $category) {
                Category::query()->firstOrCreate(['name' => $category]);
            }

            foreach (self::PRODUCTS as $offset => [$name, $sku, $category, $price, $cost, $stock, $image]) {
                Product::query()->firstOrCreate(['sku' => $sku], [
                    'name' => $name,
                    'category_id' => Category::query()->where('name', $category)->value('id'),
                    'supplier_id' => $supplier->getKey(),
                    'barcode' => '41000000000'.str_pad((string) ($offset + 1), 2, '0', STR_PAD_LEFT),
                    'selling_price' => $price,
                    'cost_price' => $cost,
                    'stock_quantity' => $stock,
                    'minimum_stock' => 6,
                    'image_key' => $image,
                ]);
            }

            Customer::query()->firstOrCreate(['customer_code' => 'C-0001'], ['name' => 'Sam Rivera', 'phone' => '(202) 555-0101']);
            Customer::query()->firstOrCreate(['customer_code' => 'C-0002'], ['name' => 'Taylor Reed', 'phone' => '+1 (202) 555-0102']);
            Register::query()->firstOrCreate(['code' => 'COUNTER-02'], ['name' => 'Side Counter', 'location' => 'Front of house']);
            $register = Register::query()->firstOrCreate(['code' => 'COUNTER-01'], ['name' => 'Main Counter', 'location' => 'Front of house']);

            if ($admin->hasRole('Admin', 'web')
                && ! CashierShift::query()->where('user_id', $admin->id)->exists()
                && ! CashierShift::query()->where('register_id', $register->getKey())->where('status', 'open')->exists()) {
                CashierShift::query()->create([
                    'user_id' => $admin->id,
                    'register_id' => $register->getKey(),
                    'opening_cash' => '100.00',
                    'opened_at' => now(),
                    'status' => 'open',
                ]);
            }
        }, 3);

        $this->call(DemoTransactionsSeeder::class);
    }

    private function seedAccount(string $name, string $email, string $password, string $role): User
    {
        $user = User::query()->firstOrCreate(['email' => $email], [
            'name' => $name,
            'password' => $password,
        ]);

        if ($user->wasRecentlyCreated) {
            $user->forceFill(['email_verified_at' => now()])->save();
            $user->assignRole($role);
        }

        return $user;
    }
}
