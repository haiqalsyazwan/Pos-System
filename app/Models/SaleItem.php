<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SaleItem extends Model
{
    protected $fillable = [
        'sale_id',
        'product_id',
        'product_name',
        'product_sku',
        'quantity',
        'uses_recipe',
        'unit_price',
        'cost_at_sale',
        'discount_amount',
        'subtotal',
    ];

    protected $hidden = ['cost_at_sale'];

    protected function casts(): array
    {
        return [
            'quantity' => 'integer',
            'uses_recipe' => 'boolean',
            'unit_price' => 'decimal:2',
            'cost_at_sale' => 'decimal:2',
            'discount_amount' => 'decimal:2',
            'subtotal' => 'decimal:2',
        ];
    }

    /** @return BelongsTo<Sale, $this> */
    public function sale(): BelongsTo
    {
        return $this->belongsTo(Sale::class);
    }

    /** @return BelongsTo<Product, $this> */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }
}
