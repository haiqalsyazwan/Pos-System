<?php

namespace App\Http\Controllers\Pos;

use App\Http\Controllers\Controller;
use App\Models\CashierShift;
use App\Models\Category;
use App\Models\Product;
use App\Models\Sale;
use App\Models\User;
use App\Services\Checkout;
use App\Services\Money;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class CheckoutController extends Controller
{
    public function index(Request $request): Response
    {
        /** @var User $user */
        $user = $request->user();

        return Inertia::render('pos/checkout', [
            'products' => fn () => Product::query()->where('is_active', true)
                ->whereNull('ingredient_unit')->with('recipeIngredients.ingredient:id,stock_quantity,is_active')
                ->whereHas('category', fn ($query) => $query->where('is_active', true))
                ->orderBy('id')
                ->get(['id', 'name', 'sku', 'barcode', 'selling_price', 'category_id', 'stock_quantity', 'image_key', 'image_path'])
                ->map(function (Product $product): Product {
                    $product->stock_quantity = $product->availableToSell();

                    return $product->unsetRelation('recipeIngredients');
                }),
            'categories' => fn () => Category::query()->where('is_active', true)->orderBy('id')->get(['id', 'name']),
            'shift' => fn () => CashierShift::query()->with('register:id,name')->where('user_id', $user->id)
                ->where('status', 'open')->first(),
            'taxRate' => Money::taxRate(),
        ]);
    }

    public function store(Request $request, Checkout $checkout): RedirectResponse
    {
        Gate::authorize('create', Sale::class);
        Gate::authorize('create payments');

        $data = $request->validate([
            'checkout_key' => ['required', 'uuid'],
            'shift_id' => ['required', 'integer', 'min:1'],
            'customer_id' => ['nullable', 'integer', 'min:1'],
            'notes' => ['nullable', 'string', 'max:500'],
            'items' => ['required', 'array', 'list', 'min:1', 'max:100'],
            'items.*' => ['required', 'array:product_id,quantity,unit_cents'],
            'items.*.product_id' => ['required', 'integer', 'min:1', 'distinct'],
            'items.*.quantity' => ['required', 'integer', 'between:1,999'],
            'items.*.unit_cents' => ['required', 'integer', 'between:0,'.Money::MAX],
            'discount_cents' => ['sometimes', 'integer', 'between:0,'.Money::MAX],
            'total_cents' => ['required', 'integer', 'between:0,'.Money::MAX],
            'payment_method' => ['required', Rule::in(['cash', 'card', 'transfer'])],
            'tendered_cents' => ['nullable', 'required_if:payment_method,cash', 'integer', 'between:0,'.Money::MAX],
            'reference' => ['nullable', 'string', 'max:100'],
        ]);
        $discount = (int) ($data['discount_cents'] ?? 0);

        if (isset($data['customer_id'])) {
            Gate::authorize('view customers');
        }

        if ($discount > 0) {
            Gate::authorize('manage payments');
        }

        /** @var User $user */
        $user = $request->user();
        $sale = $checkout->complete($user, [
            'checkout_key' => (string) $data['checkout_key'],
            'shift_id' => (int) $data['shift_id'],
            'customer_id' => isset($data['customer_id']) ? (int) $data['customer_id'] : null,
            'notes' => isset($data['notes']) ? (string) $data['notes'] : null,
            'items' => array_values(array_map(fn (array $item) => [
                'product_id' => (int) $item['product_id'],
                'quantity' => (int) $item['quantity'],
                'unit_cents' => (int) $item['unit_cents'],
            ], $data['items'])),
            'payment_method' => (string) $data['payment_method'],
            'tendered_cents' => isset($data['tendered_cents']) ? (int) $data['tendered_cents'] : null,
            'reference' => isset($data['reference']) ? (string) $data['reference'] : null,
            'discount_cents' => $discount,
            'total_cents' => (int) $data['total_cents'],
        ]);

        return to_route('pos.sales.show', $sale)->with('notice', 'Payment recorded.');
    }

    public function reverse(Request $request, Sale $sale, Checkout $checkout, string $action): RedirectResponse
    {
        Gate::authorize($action, $sale);
        $data = $request->validate(['reason' => ['required', 'string', 'max:500']]);
        /** @var User $user */
        $user = $request->user();
        $status = $action === 'refund' ? 'refunded' : 'cancelled';
        $checkout->reverse($sale, $user, $status, $data['reason']);

        return to_route('pos.sales.show', $sale)->with('notice', "Sale {$status}.");
    }
}
