<?php

namespace App\Services;

use App\Models\Sale;
use Brick\Math\BigInteger;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;

/**
 * @phpstan-type ProductRow array{
 *   product_id: int, name: string, sku: string, currency: string, units: int, reversed_units: int,
 *   revenue_cents: int, cost_cents: int|null, profit_cents: int|null
 * }
 */
final class ProductSales
{
    /** @return list<ProductRow> */
    public function forPeriod(string $from, string $to): array
    {
        $rows = [];
        $sales = Sale::query()->whereIn('status', ['completed', 'refunded', 'cancelled'])
            ->where('created_at', '>=', $from.' 00:00:00')
            ->where('created_at', '<', CarbonImmutable::parse($to)->addDay()->startOfDay())
            ->with(['items' => fn ($query) => $query->orderBy('id'), 'items.product:id,name,sku', 'restocks'])
            ->lazyById(250);

        foreach ($sales as $sale) {
            $currency = $sale->currency ?? (string) config('pos.currency');
            $reversed = $sale->status !== 'completed';
            $restocked = $sale->restocks->keyBy('product_id');
            $discount = Money::cents($sale->discount_amount);
            $subtotal = $sale->items->sum(fn ($item) => Money::cents($item->subtotal));
            $runningSubtotal = 0;
            $allocated = 0;

            foreach ($sale->items as $item) {
                $revenue = 0;

                if (! $reversed) {
                    $lineSubtotal = Money::cents($item->subtotal);
                    $runningSubtotal += $lineSubtotal;
                    // Allocate by cumulative subtotal so every cent of the order discount is assigned.
                    $share = $discount > 0 && $subtotal > 0
                        ? BigInteger::of($discount)->multipliedBy($runningSubtotal)
                            ->dividedBy($subtotal, RoundingMode::Down)->toInt()
                        : 0;
                    $revenue = $lineSubtotal - ($share - $allocated);
                    $allocated = $share;
                }

                $cost = match (true) {
                    $reversed && $restocked->has($item->product_id) => 0,
                    $item->cost_at_sale !== null => Money::cents($item->cost_at_sale),
                    default => null,
                };
                $key = $item->product_id.':'.$currency;
                $row = $rows[$key] ?? [
                    'product_id' => $item->product_id,
                    'name' => '',
                    'sku' => '',
                    'currency' => $currency,
                    'units' => 0,
                    'reversed_units' => 0,
                    'revenue_cents' => 0,
                    'cost_cents' => 0,
                    'profit_cents' => null,
                ];

                $row['name'] = $item->product_name ?? $item->product->name;
                $row['sku'] = $item->product_sku ?? $item->product->sku;
                $row['units'] += $reversed ? 0 : $item->quantity;
                $row['reversed_units'] += $reversed ? $item->quantity : 0;
                $row['revenue_cents'] += $revenue;
                $row['cost_cents'] = $row['cost_cents'] === null || $cost === null ? null : $row['cost_cents'] + $cost;
                $row['profit_cents'] = $row['cost_cents'] === null ? null : $row['revenue_cents'] - $row['cost_cents'];
                $rows[$key] = $row;
            }
        }

        usort($rows, fn (array $a, array $b) => $b['units'] <=> $a['units']
            ?: strcasecmp($a['name'], $b['name']) ?: $a['product_id'] <=> $b['product_id'] ?: strcmp($a['currency'], $b['currency']));

        return $rows;
    }
}
