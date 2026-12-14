<?php

namespace App\Http\Controllers\Pos;

use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Models\PurchaseItem;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class RecipeController extends Controller
{
    public function edit(Product $product): Response
    {
        abort_if($product->ingredient_unit !== null, 404);

        return Inertia::render('pos/recipe', [
            'product' => $product->only(['id', 'name', 'sku', 'stock_quantity']),
            'recipe' => $product->recipeIngredients()->orderBy('id')->get(['ingredient_id', 'quantity']),
            'ingredients' => Product::query()->whereNotNull('ingredient_unit')
                ->orderBy('name')->get(['id', 'name', 'sku', 'ingredient_unit', 'stock_quantity', 'is_active']),
        ]);
    }

    public function update(Request $request, Product $product): RedirectResponse
    {
        abort_if($product->ingredient_unit !== null, 404);

        $data = $request->validate([
            'ingredients' => ['present', 'array', 'list', 'max:50'],
            'ingredients.*' => ['required', 'array:ingredient_id,quantity'],
            'ingredients.*.ingredient_id' => ['required', 'integer', 'distinct', Rule::exists('products', 'id')->whereNotNull('ingredient_unit')],
            'ingredients.*.quantity' => ['required', 'integer', 'between:1,99999'],
        ]);

        DB::transaction(function () use ($product, $data): void {
            $locked = Product::query()->lockForUpdate()->findOrFail($product->id);

            if ($data['ingredients'] !== [] && ! $locked->recipeIngredients()->exists() &&
                ($locked->stock_quantity !== 0 || PurchaseItem::query()->where('product_id', $locked->id)
                    ->whereHas('purchase', fn ($query) => $query->whereIn('status', ['pending', 'partially received']))->exists())) {
                throw ValidationException::withMessages([
                    'ingredients' => 'Use or adjust the remaining finished-product stock to zero and complete any open purchase orders before adding a recipe.',
                ]);
            }

            $locked->recipeIngredients()->delete();
            $locked->recipeIngredients()->createMany($data['ingredients']);
        }, 3);

        return back()->with('notice', 'Recipe saved.');
    }
}
