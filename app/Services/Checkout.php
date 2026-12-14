<?php

namespace App\Services;

use App\Models\CashierShift;
use App\Models\Customer;
use App\Models\Payment;
use App\Models\Product;
use App\Models\Sale;
use App\Models\User;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class Checkout
{
    public function __construct(private StockLedger $stock) {}

    /**
     * @param array{
     *   checkout_key: string, shift_id: int, customer_id?: int|null, notes?: string|null,
     *   items: list<array{product_id: int, quantity: int, unit_cents: int}>, discount_cents: int,
     *   payment_method: string, tendered_cents?: int|null, reference?: string|null, total_cents: int
     * } $data
     */
    public function complete(User $user, array $data): Sale
    {
        return DB::transaction(function () use ($user, $data): Sale {
            $fingerprint = hash('sha256', json_encode($data, JSON_THROW_ON_ERROR));
            $existing = Sale::query()->where('checkout_key', $data['checkout_key'])->first();

            if ($existing) {
                if ($existing->user_id !== $user->id || $existing->checkout_fingerprint !== $fingerprint) {
                    throw ValidationException::withMessages(['checkout_key' => 'That checkout was already submitted with different details.']);
                }

                return $existing;
            }

            $shift = CashierShift::query()->whereKey($data['shift_id'])->where('user_id', $user->id)
                ->where('status', 'open')->lockForUpdate()->first();

            if (! $shift) {
                throw ValidationException::withMessages(['shift_id' => 'Open a register shift before taking payment.']);
            }

            $customerId = $data['customer_id'] ?? null;

            if ($customerId && ! Customer::query()->whereKey($customerId)->where('is_active', true)->exists()) {
                throw ValidationException::withMessages(['customer_id' => 'Select an active customer.']);
            }

            $products = Product::query()->whereIn('id', array_column($data['items'], 'product_id'))
                ->whereHas('category', fn ($query) => $query->where('is_active', true))
                ->with('recipeIngredients')->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            $requirements = [];
            $subtotal = 0;

            foreach ($data['items'] as $item) {
                $product = $products->get($item['product_id']);

                if (! $product || ! $product->is_active || $product->ingredient_unit !== null ||
                    ($product->recipeIngredients->isEmpty() && $product->stock_quantity < $item['quantity'])) {
                    $name = $product->name ?? 'A product';
                    throw ValidationException::withMessages(['items' => "{$name} no longer has enough stock. Update the basket and try again."]);
                }

                $unit = Money::cents($product->selling_price);

                if ($unit !== $item['unit_cents']) {
                    throw ValidationException::withMessages(['items' => "The price of {$product->name} changed. Update the basket and try again."]);
                }

                foreach ($product->recipeIngredients as $line) {
                    $requirements[$line->ingredient_id] = ($requirements[$line->ingredient_id] ?? 0)
                        + $line->quantity * $item['quantity'];
                }

                $subtotal += $unit * $item['quantity'];
            }

            $ingredients = Product::query()->whereKey(array_keys($requirements))->orderBy('id')->lockForUpdate()->get()->keyBy('id');

            foreach ($ingredients as $ingredient) {
                if (! $ingredient->is_active || $ingredient->stock_quantity < $requirements[$ingredient->id]) {
                    throw ValidationException::withMessages(['items' => "Not enough {$ingredient->name} for this order. Update the basket and try again."]);
                }
            }

            $discount = $data['discount_cents'];

            if ($discount > $subtotal) {
                throw ValidationException::withMessages(['discount_cents' => 'The discount cannot exceed the subtotal.']);
            }

            $tax = Money::tax($subtotal - $discount);
            $total = $subtotal - $discount + $tax;
            $cash = $data['payment_method'] === 'cash';
            $tendered = $data['tendered_cents'] ?? 0;

            if ($total > Money::MAX || $total !== $data['total_cents']) {
                throw ValidationException::withMessages(['total_cents' => 'The order total changed or exceeds the limit. Review the basket before paying.']);
            }

            if ($cash && $tendered < $total) {
                throw ValidationException::withMessages(['tendered_cents' => 'Cash received must cover the order total.']);
            }

            $sale = Sale::query()->create([
                'user_id' => $user->id,
                'customer_id' => $customerId,
                'cashier_shift_id' => $shift->getKey(),
                'invoice_number' => 'S-'.Str::ulid(),
                'checkout_key' => $data['checkout_key'],
                'checkout_fingerprint' => $fingerprint,
                'currency' => config('pos.currency'),
                'subtotal' => Money::decimal($subtotal),
                'discount_amount' => Money::decimal($discount),
                'tax_amount' => Money::decimal($tax),
                'total_amount' => Money::decimal($total),
                'status' => 'completed',
                'notes' => $data['notes'] ?? null,
            ]);

            foreach ($data['items'] as $item) {
                $product = $products->get($item['product_id']);
                $sale->items()->create([
                    'product_id' => $product->getKey(),
                    'product_name' => $product->name,
                    'product_sku' => $product->sku,
                    'quantity' => $item['quantity'],
                    'uses_recipe' => $product->recipeIngredients->isNotEmpty(),
                    'unit_price' => Money::decimal($item['unit_cents']),
                    'cost_at_sale' => $this->costAtSale($product, $ingredients, $item['quantity']),
                    'subtotal' => Money::decimal($item['unit_cents'] * $item['quantity']),
                ]);
                if ($product->recipeIngredients->isEmpty()) {
                    $this->stock->move($product, -$item['quantity'], $user->id, 'sale', $sale);
                }
            }

            foreach ($ingredients as $ingredient) {
                $this->stock->move($ingredient, -$requirements[$ingredient->id], $user->id, 'ingredient usage', $sale);
            }

            $sale->payments()->create([
                'cashier_shift_id' => $shift->getKey(),
                'payment_method' => $data['payment_method'],
                'amount' => Money::decimal($total),
                'reference_number' => $data['reference'] ?? null,
                'paid_at' => now(),
                'cash_tendered' => $cash ? Money::decimal($tendered) : null,
                'change_given' => $cash ? Money::decimal($tendered - $total) : null,
            ]);

            return $sale;
        }, 3);
    }

    /** @param Collection<int, Product> $ingredients */
    private function costAtSale(Product $product, Collection $ingredients, int $quantity): ?string
    {
        if ($product->recipeIngredients->isEmpty()) {
            $cost = Money::cents($product->cost_price);

            return $cost > 0 ? Money::decimal($cost * $quantity) : null;
        }

        $cost = BigDecimal::zero();

        foreach ($product->recipeIngredients as $line) {
            $ingredient = $ingredients->get($line->ingredient_id);
            $unitCost = $ingredient?->ingredient_cost;

            if ($unitCost === null && $ingredient && Money::cents($ingredient->cost_price) > 0) {
                $unitCost = $ingredient->cost_price;
            }

            if ($unitCost === null) {
                return null;
            }

            $cost = $cost->plus(BigDecimal::of((string) $unitCost)->multipliedBy($line->quantity));
        }

        return (string) $cost->multipliedBy($quantity)->toScale(2, RoundingMode::HalfUp);
    }

    public function reverse(Sale $sale, User $user, string $status, string $reason): void
    {
        DB::transaction(function () use ($sale, $user, $status, $reason): void {
            $sale = Sale::query()->whereKey($sale->getKey())->lockForUpdate()->firstOrFail();

            if ($sale->status !== 'completed') {
                throw ValidationException::withMessages(['sale' => 'Only a completed sale can be reversed.']);
            }

            $shift = CashierShift::query()->where('user_id', $user->id)->where('status', 'open')->lockForUpdate()->first();
            /** @var Collection<int, Payment> $payments */
            $payments = $sale->payments()->where('status', 'completed')->get();

            if (! $shift && $payments->contains('payment_method', 'cash')) {
                throw ValidationException::withMessages(['sale' => 'An open shift is required to return cash.']);
            }

            foreach ($sale->items()->orderBy('product_id')->get() as $item) {
                if ($item->uses_recipe) {
                    continue;
                }

                $product = Product::query()->whereKey($item->product_id)->lockForUpdate()->firstOrFail();

                if (! $product->recipeIngredients()->exists()) {
                    $this->stock->move($product, $item->quantity, $user->id, $status, $sale, $reason);
                }
            }

            foreach ($payments as $payment) {
                $sale->payments()->create([
                    'cashier_shift_id' => $shift?->getKey(),
                    'payment_method' => $payment->payment_method,
                    'amount' => Money::decimal(-Money::cents($payment->amount)),
                    'reference_number' => $payment->reference_number,
                    'status' => $status,
                    'paid_at' => now(),
                ]);
            }

            $sale->update([
                'status' => $status,
                'reversed_at' => now(),
                'reversed_by' => $user->id,
                'reversal_reason' => $reason,
            ]);
        }, 3);
    }
}
