<?php

namespace Database\Seeders;

use App\Models\CashierShift;
use App\Models\Customer;
use App\Models\Payment;
use App\Models\Product;
use App\Models\Purchase;
use App\Models\Register;
use App\Models\Sale;
use App\Models\Supplier;
use App\Models\User;
use App\Services\Checkout;
use App\Services\Money;
use App\Services\StockLedger;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class DemoTransactionsSeeder extends Seeder
{
    private const CUSTOMERS = [
        ['C-DEMO-001', 'Jamie Chen', 'jamie@example.test'],
        ['C-DEMO-002', 'Jordan Quinn', 'jordan@example.test'],
        ['C-DEMO-003', 'Casey Patel', 'casey@example.test'],
        ['C-DEMO-004', 'Avery Tan', 'avery@example.test'],
    ];

    private const BASKETS = [
        ['COF-001', 'BAK-001'],
        ['COF-002', 'BAK-002'],
        ['DRK-001', 'KIT-001'],
        ['COF-003', 'KIT-002'],
        ['COF-001', 'BAK-002'],
        ['COF-002', 'BAK-001'],
        ['DRK-001', 'KIT-001'],
    ];

    public function run(Checkout $checkout, StockLedger $stock): void
    {
        if (! app()->environment('local') || ! config('pos.demo')) {
            throw new RuntimeException('Demo seeding requires a local environment and POS_DEMO=true.');
        }

        DB::transaction(function () use ($checkout, $stock): void {
            // The first checkout only persists if the entire batch commits.
            if (Sale::query()->where('checkout_key', $this->checkoutKey(0))->exists()) {
                return;
            }

            $cashier = User::query()->where('email', 'cashier@gmail.com')->role('Cashier', 'web')->firstOrFail();
            $manager = User::query()->where('email', 'manager@gmail.com')->role('Manager', 'web')->firstOrFail();
            $supplier = Supplier::query()->where('name', 'Juniper Provisions')->firstOrFail();
            $register = Register::query()->firstOrCreate(['code' => 'COUNTER-DEMO-HISTORY'], [
                'name' => 'Demo History Counter',
                'location' => 'Training',
                'is_active' => false,
            ]);

            $customers = [];

            foreach (self::CUSTOMERS as [$code, $name, $email]) {
                $customers[] = Customer::query()->firstOrCreate(['customer_code' => $code], [
                    'name' => $name,
                    'email' => $email,
                ]);
            }

            $latest = now()->toImmutable()->subMinutes(30);
            Date::withTestNow($latest->subDays(7), function () use ($manager, $supplier, $stock): void {
                $this->purchase('DEMO-PO-001', $supplier, $manager, $stock, [
                    'COF-001' => 12, 'COF-002' => 8, 'BAK-001' => 12, 'BAK-002' => 8,
                    'COF-003' => 8, 'DRK-001' => 8, 'KIT-001' => 8, 'KIT-002' => 8,
                ], true);
            });

            for ($day = 0; $day < 7; $day++) {
                $lastSale = $latest->subDays(6 - $day);
                $shift = CashierShift::query()->create([
                    'user_id' => $cashier->id,
                    'register_id' => $register->getKey(),
                    'status' => 'open',
                    'opened_at' => $lastSale->subHours(2),
                    'opening_cash' => '100.00',
                    'notes' => 'Demo shift history',
                ]);

                foreach (['cash', 'card', 'transfer'] as $slot => $method) {
                    $order = $day * 3 + $slot;
                    $customer = $slot === 0 ? null : $customers[$order % count($customers)];
                    Date::withTestNow($lastSale->subMinutes((2 - $slot) * 25), function () use ($checkout, $cashier, $shift, $order, $method, $customer): void {
                        $this->sale($checkout, $cashier, $shift, $order, $method, $customer);
                    });
                }

                $cash = Payment::query()->where('cashier_shift_id', $shift->getKey())->where('payment_method', 'cash')
                    ->pluck('amount')->sum(fn ($amount) => Money::cents($amount));
                $expected = Money::cents($shift->opening_cash) + $cash;
                $difference = $day === 2 ? -50 : 0;
                $shift->update([
                    'status' => 'closed',
                    'closed_at' => $lastSale->addMinutes(10),
                    'expected_cash' => Money::decimal($expected),
                    'closing_cash' => Money::decimal($expected + $difference),
                    'cash_difference' => Money::decimal($difference),
                ]);
            }

            $this->purchase('DEMO-PO-002', $supplier, $manager, $stock, ['BAK-001' => 6, 'KIT-002' => 6], false);
        }, 3);
    }

    private function checkoutKey(int $order): string
    {
        return sprintf('de000000-0000-4000-8000-%012d', $order);
    }

    private function sale(Checkout $checkout, User $cashier, CashierShift $shift, int $order, string $method, ?Customer $customer): void
    {
        $items = [];
        $subtotal = 0;

        foreach (self::BASKETS[$order % count(self::BASKETS)] as $line => $sku) {
            $product = Product::query()->where('sku', $sku)->firstOrFail();
            $quantity = $line === 0 && $order % 3 === 0 ? 2 : 1;
            $price = Money::cents($product->selling_price);
            $subtotal += $price * $quantity;
            $items[] = ['product_id' => (int) $product->getKey(), 'quantity' => $quantity, 'unit_cents' => $price];
        }

        $total = $subtotal + Money::tax($subtotal);
        $checkout->complete($cashier, [
            'checkout_key' => $this->checkoutKey($order),
            'shift_id' => (int) $shift->getKey(),
            'customer_id' => $customer ? (int) $customer->getKey() : null,
            'items' => $items,
            'discount_cents' => 0,
            'payment_method' => $method,
            'tendered_cents' => $method === 'cash' ? $total + 250 : null,
            'reference' => $method === 'cash' ? null : sprintf('DEMO-%03d', $order + 1),
            'total_cents' => $total,
            'notes' => 'Demo sale',
        ]);
    }

    /** @param array<string, int> $quantities */
    private function purchase(string $number, Supplier $supplier, User $manager, StockLedger $stock, array $quantities, bool $received): void
    {
        $purchase = Purchase::query()->create([
            'purchase_number' => $number,
            'user_id' => $manager->id,
            'supplier_id' => $supplier->getKey(),
            'status' => $received ? 'received' : 'pending',
            'purchase_date' => today(),
            'notes' => 'Demo purchase order',
        ]);
        $total = 0;

        foreach ($quantities as $sku => $quantity) {
            $product = Product::query()->where('sku', $sku)->lockForUpdate()->firstOrFail();
            $cost = Money::cents($product->cost_price);
            $lineTotal = $cost * $quantity;
            $total += $lineTotal;
            $purchase->items()->create([
                'product_id' => $product->getKey(),
                'quantity' => $quantity,
                'quantity_received' => $received ? $quantity : 0,
                'unit_cost' => Money::decimal($cost),
                'subtotal' => Money::decimal($lineTotal),
            ]);

            if ($received) {
                $stock->move($product, $quantity, $manager->id, 'purchase', $purchase);
            }
        }

        $purchase->update(['subtotal' => Money::decimal($total), 'total_amount' => Money::decimal($total)]);
    }
}
