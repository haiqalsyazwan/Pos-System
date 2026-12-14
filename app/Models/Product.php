<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Product extends Model
{
    protected $fillable = [
        'category_id',
        'supplier_id',
        'sku',
        'barcode',
        'name',
        'description',
        'image_key',
        'cost_price',
        'ingredient_cost',
        'selling_price',
        'stock_quantity',
        'minimum_stock',
        'ingredient_unit',
        'is_active',
    ];

    protected $hidden = ['image_path'];

    protected $appends = ['image_url'];

    public function getImageUrlAttribute(): ?string
    {
        return $this->image_path ? route('pos.products.image', [
            'product' => $this->getKey(),
            'v' => basename($this->image_path),
        ], absolute: false) : null;
    }

    protected function casts(): array
    {
        return [
            'cost_price' => 'decimal:2',
            'ingredient_cost' => 'decimal:6',
            'selling_price' => 'decimal:2',
            'stock_quantity' => 'integer',
            'minimum_stock' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    /** @return BelongsTo<Category, $this> */
    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    /** @return BelongsTo<Supplier, $this> */
    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
    }

    /** @return HasMany<RecipeIngredient, $this> */
    public function recipeIngredients(): HasMany
    {
        return $this->hasMany(RecipeIngredient::class);
    }

    /** @return non-negative-int */
    public function availableToSell(): int
    {
        if ($this->recipeIngredients->isEmpty()) {
            return $this->stock_quantity;
        }

        return max(0, $this->recipeIngredients->min(fn (RecipeIngredient $line) => $line->ingredient->is_active
            ? intdiv($line->ingredient->stock_quantity, $line->quantity)
            : 0));
    }

    /** @return HasMany<SaleItem, $this> */
    public function saleItems(): HasMany
    {
        return $this->hasMany(SaleItem::class);
    }

    /** @return HasMany<PurchaseItem, $this> */
    public function purchaseItems(): HasMany
    {
        return $this->hasMany(PurchaseItem::class);
    }

    /** @return HasMany<InventoryMovement, $this> */
    public function inventoryMovements(): HasMany
    {
        return $this->hasMany(InventoryMovement::class);
    }
}
