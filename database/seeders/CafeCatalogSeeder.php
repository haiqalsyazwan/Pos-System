<?php

namespace Database\Seeders;

use App\Models\Category;
use App\Models\Product;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class CafeCatalogSeeder extends Seeder
{
    private const MENU = [
        'Kopi' => [
            ['KOPI-001', 'Espresso', '6.00'],
            ['KOPI-002', 'Americano', '8.00'],
            ['KOPI-003', 'Cappuccino', '11.00'],
            ['KOPI-004', 'Caffè Latte', '11.00'],
            ['KOPI-005', 'Iced Latte', '12.00'],
            ['KOPI-006', 'Kopi Susu Gula Melaka', '13.00'],
        ],
        'Teh & Minuman' => [
            ['MIN-001', 'Teh Tarik', '5.00'],
            ['MIN-002', 'Teh O Limau Ais', '6.00'],
            ['MIN-003', 'Teh Lemon Ais', '7.00'],
            ['MIN-004', 'Iced Matcha Latte', '14.00'],
            ['MIN-005', 'Coklat Panas', '11.00'],
            ['MIN-006', 'Jus Oren', '9.00'],
        ],
        'Nasi & Hidangan Utama' => [
            ['NASI-001', 'Nasi Lemak', '8.90'],
            ['NASI-002', 'Nasi Lemak Ayam Berempah', '14.90'],
            ['NASI-003', 'Nasi Goreng Kampung', '12.90'],
            ['HID-001', 'Mee Kari', '13.90'],
            ['HID-002', 'Spaghetti Aglio Olio', '16.90'],
        ],
        'Sarapan & Roti' => [
            ['ROTI-001', 'Roti Bakar Kaya Mentega', '6.90'],
            ['ROTI-002', 'Telur Separuh Masak', '4.50'],
            ['ROTI-003', 'Roti Bakar Telur Hancur', '9.90'],
            ['ROTI-004', 'Sandwic Ayam Panggang', '13.90'],
        ],
        'Snek & Sampingan' => [
            ['SNEK-001', 'Karipap Kentang', '3.50'],
            ['SNEK-002', 'Kentang Goreng', '8.90'],
            ['SNEK-003', 'Cucur Udang', '8.90'],
            ['SNEK-004', 'Chicken Popcorn', '10.90'],
        ],
        'Pastri & Pencuci Mulut' => [
            ['MANIS-001', 'Pain au Chocolat', '9.00'],
            ['MANIS-002', 'Banana Loaf', '7.50'],
            ['MANIS-003', 'Burnt Cheesecake', '13.90'],
            ['MANIS-004', 'Pandan Gula Melaka Cake', '12.90'],
            ['MANIS-005', 'Chocolate Fudge Brownie', '9.90'],
        ],
    ];

    public function run(): void
    {
        DB::transaction(function (): void {
            foreach (self::MENU as $categoryName => $items) {
                $category = Category::query()->firstOrCreate(['name' => $categoryName]);

                foreach ($items as [$sku, $name, $price]) {
                    if (Product::query()->whereRaw('LOWER(name) = LOWER(?)', [$name])->exists()) {
                        continue;
                    }

                    Product::query()->firstOrCreate(['sku' => $sku], [
                        'category_id' => $category->id,
                        'name' => $name,
                        'selling_price' => $price,
                    ]);
                }
            }
        }, 3);
    }
}
