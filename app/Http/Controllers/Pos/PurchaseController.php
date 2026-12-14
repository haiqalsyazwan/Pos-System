<?php

namespace App\Http\Controllers\Pos;

use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Models\Purchase;
use App\Models\Supplier;
use App\Models\User;
use App\Services\Money;
use App\Services\StockLedger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class PurchaseController extends Controller
{
    public function index(): Response
    {
        return $this->orders();
    }

    public function supplierHistory(Supplier $supplier): Response
    {
        return $this->orders($supplier);
    }

    private function orders(?Supplier $supplier = null): Response
    {
        $query = $supplier ? $supplier->purchases()->getQuery() : Purchase::query();

        return Inertia::render('pos/purchases', [
            'supplier' => $supplier?->only(['id', 'name', 'company_name']),
            'purchases' => $query->with('supplier:id,name')
                ->withSum('items as ordered_units', 'quantity')
                ->withSum('items as received_units', 'quantity_received')
                ->orderByDesc('purchase_date')->latest('id')->paginate(20),
        ]);
    }

    public function create(): Response
    {
        return $this->form();
    }

    public function show(Purchase $purchase): Response
    {
        return $this->form($purchase);
    }

    public function store(Request $request): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $purchase = $this->save($request, $user);

        return to_route('pos.purchases.show', $purchase)->with('notice', 'Purchase order created.');
    }

    public function update(Request $request, Purchase $purchase): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $this->save($request, $user, $purchase);

        return back()->with('notice', 'Purchase order updated.');
    }

    public function destroy(Purchase $purchase): RedirectResponse
    {
        DB::transaction(fn () => $this->pending($purchase)->delete(), 3);

        return to_route('pos.purchases')->with('notice', 'Purchase order deleted.');
    }

    public function receive(Request $request, Purchase $purchase, StockLedger $stock): RedirectResponse
    {
        /** @var array{items?: list<array{id: int|string, quantity: int|string, expected_received: int|string}>} $data */
        $data = $request->validate([
            'items' => ['sometimes', 'required', 'array', 'list', 'max:100'],
            'items.*' => ['required', 'array:id,quantity,expected_received'],
            'items.*.id' => ['required', 'integer', 'distinct'],
            'items.*.quantity' => ['required', 'integer', 'between:1,99999'],
            'items.*.expected_received' => ['required', 'integer', 'between:0,99999'],
        ]);
        $delivery = isset($data['items']) ? collect($data['items'])->keyBy('id') : null;

        /** @var User $user */
        $user = $request->user();
        $complete = DB::transaction(function () use ($purchase, $delivery, $user, $stock): bool {
            // The original receive action completed an untouched order in one request.
            $purchase = $delivery === null ? $this->pending($purchase) : $this->locked($purchase);

            if (! in_array($purchase->status, ['pending', 'partially received'], true)) {
                throw ValidationException::withMessages(['purchase' => 'This purchase order has already been received.']);
            }

            $items = $purchase->items()->orderBy('product_id')->get()->keyBy('id');

            if ($items->isEmpty() || ($delivery !== null && $delivery->keys()->diff($items->keys())->isNotEmpty())) {
                throw ValidationException::withMessages(['items' => 'Choose items from this purchase order.']);
            }

            foreach ($items as $item) {
                $line = $delivery?->get($item->id);

                if ($delivery !== null && $line === null) {
                    continue;
                }

                if ($line !== null && (int) $line['expected_received'] !== $item->quantity_received) {
                    throw ValidationException::withMessages(['items' => 'The received quantities changed. Close and reopen this form to check the latest totals.']);
                }

                $remaining = $item->quantity - $item->quantity_received;
                $quantity = $line === null ? $remaining : (int) $line['quantity'];
                $product = Product::query()->lockForUpdate()->whereKey($item->product_id)->firstOrFail();

                if ($quantity > $remaining) {
                    throw ValidationException::withMessages(['items' => "Only {$remaining} units of {$product->name} are outstanding."]);
                }

                $stock->move($product, $quantity, $user->id, 'purchase', $purchase);
                $item->increment('quantity_received', $quantity);
            }

            $complete = $items->every(fn ($item) => $item->quantity_received === $item->quantity);
            $purchase->update(['status' => $complete ? 'received' : 'partially received']);

            return $complete;
        }, 3);

        return back()->with('notice', $complete
            ? 'Purchase fully received. Inventory updated.'
            : 'Delivery recorded. Outstanding quantities are still open.');
    }

    private function form(?Purchase $purchase = null): Response
    {
        $editing = $purchase ? $purchase->status === 'pending' && Gate::allows('edit purchases') : Gate::allows('create purchases');

        return Inertia::render('pos/purchase', [
            'purchase' => $purchase?->load(['supplier:id,name', 'items.product:id,name,sku,ingredient_unit']),
            'receipts' => $purchase?->receipts()->with(['product:id,name,sku,ingredient_unit', 'user:id,name'])->latest('id')->paginate(20),
            'products' => $editing ? Product::query()->where('is_active', true)->doesntHave('recipeIngredients')->orderBy('name')->get(['id', 'name', 'sku', 'cost_price', 'ingredient_unit']) : [],
            'suppliers' => $editing ? Supplier::query()->where('is_active', true)->orderBy('name')->get(['id', 'name']) : [],
            'today' => today()->toDateString(),
        ]);
    }

    private function save(Request $request, User $user, ?Purchase $purchase = null): Purchase
    {
        $data = $request->validate([
            'supplier_id' => ['required', 'integer', 'exists:suppliers,id'],
            'purchase_date' => ['required', 'date_format:Y-m-d'],
            'notes' => ['nullable', 'string', 'max:500'],
            'items' => ['required', 'array', 'list', 'min:1', 'max:100'],
            'items.*' => ['required', 'array:product_id,quantity,unit_cost'],
            'items.*.product_id' => ['required', 'integer', 'distinct', 'exists:products,id'],
            'items.*.quantity' => ['required', 'integer', 'between:1,99999'],
            'items.*.unit_cost' => ['required', 'numeric', 'decimal:0,2', 'between:0,999999.99'],
        ]);

        return DB::transaction(function () use ($data, $user, $purchase): Purchase {
            $items = [];
            $subtotal = 0;

            foreach ($data['items'] as $item) {
                $line = Money::cents($item['unit_cost']) * $item['quantity'];
                $subtotal += $line;
                $items[] = [...$item, 'subtotal' => Money::decimal($line)];
            }

            if ($subtotal > Money::MAX) {
                throw ValidationException::withMessages(['items' => 'The purchase total exceeds the limit.']);
            }

            $purchase = $purchase ? $this->pending($purchase) : new Purchase([
                'user_id' => $user->id,
                'purchase_number' => 'P-'.Str::ulid(),
                'status' => 'pending',
            ]);
            $products = Product::query()->whereIn('id', array_column($items, 'product_id'))
                ->withExists('recipeIngredients')->orderBy('id')->lockForUpdate()->get();

            if ($products->contains('recipe_ingredients_exists', true)) {
                throw ValidationException::withMessages(['items' => 'Order the ingredients for a recipe rather than the prepared product.']);
            }

            $purchase->fill([
                'supplier_id' => $data['supplier_id'],
                'purchase_date' => $data['purchase_date'],
                'notes' => $data['notes'] ?? null,
                'subtotal' => Money::decimal($subtotal),
                'total_amount' => Money::decimal($subtotal),
            ])->save();
            $purchase->items()->delete();
            $purchase->items()->createMany($items);

            return $purchase;
        }, 3);
    }

    private function pending(Purchase $purchase): Purchase
    {
        $locked = $this->locked($purchase);

        if ($locked->status !== 'pending') {
            throw ValidationException::withMessages(['purchase' => 'Only purchase orders with no deliveries can be changed.']);
        }

        return $locked;
    }

    private function locked(Purchase $purchase): Purchase
    {
        return Purchase::query()->lockForUpdate()->whereKey($purchase->getKey())->firstOrFail();
    }
}
