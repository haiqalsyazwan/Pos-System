<?php

namespace App\Services;

use App\Models\InventoryMovement;
use App\Models\Product;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;

final class StockLedger
{
    // Call inside a transaction with the product row locked.
    public function move(Product $product, int $quantity, int $userId, string $type, ?Model $reference = null, ?string $notes = null): void
    {
        $before = $product->stock_quantity;
        $after = $before + $quantity;

        if ($after < 0 || $after > 2_000_000_000) {
            throw ValidationException::withMessages(['stock' => "The stock change is out of range for {$product->name}. Available: {$before}."]);
        }

        $product->update(['stock_quantity' => $after]);
        InventoryMovement::query()->create([
            'product_id' => $product->getKey(),
            'user_id' => $userId,
            'type' => $type,
            'quantity' => $quantity,
            'stock_before' => $before,
            'stock_after' => $after,
            'reference_type' => $reference?->getMorphClass(),
            'reference_id' => $reference?->getKey(),
            'notes' => $notes,
        ]);
    }
}
