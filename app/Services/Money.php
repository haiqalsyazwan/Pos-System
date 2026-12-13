<?php

namespace App\Services;

final class Money
{
    public const MAX = 9_999_999_999;

    public static function cents(string|int|float $value): int
    {
        if (is_float($value)) {
            return (int) round($value * 100);
        }

        [$whole, $fraction] = array_pad(explode('.', ltrim((string) $value, '-+'), 2), 2, '');
        $amount = (int) $whole * 100 + (int) substr(str_pad($fraction, 2, '0'), 0, 2);

        return str_starts_with((string) $value, '-') ? -$amount : $amount;
    }

    public static function decimal(int $cents): string
    {
        $absolute = abs($cents);

        return sprintf('%s%d.%02d', $cents < 0 ? '-' : '', intdiv($absolute, 100), $absolute % 100);
    }

    public static function tax(int $subtotal): int
    {
        return intdiv($subtotal * self::taxRate() + 5_000, 10_000);
    }

    public static function taxRate(): int
    {
        return max(0, min(10_000, (int) config('pos.tax_basis_points')));
    }
}
