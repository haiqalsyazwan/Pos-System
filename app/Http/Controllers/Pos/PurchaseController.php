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
        return Inertia::render('pos/purchases', [
            'purchases' => Purchase::query()->with('supplier:id,name')->latest('id')->paginate(20),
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
        /** @var User $user */
        $user = $request->user();
        DB::transaction(function () use ($purchase, $user, $stock): void {
            $purchase = $this->pending($purchase);

            foreach ($purchase->items()->orderBy('product_id')->get() as $item) {
                $product = Product::query()->lockForUpdate()->whereKey($item->product_id)->firstOrFail();
                $stock->move($product, $item->quantity, $user->id, 'purchase', $purchase);
            }

            $purchase->update(['status' => 'received']);
        }, 3);

        return back()->with('notice', 'Purchase received. Inventory updated.');
    }

    private function form(?Purchase $purchase = null): Response
    {
        $editing = $purchase ? $purchase->status === 'pending' && Gate::allows('edit purchases') : Gate::allows('create purchases');

        return Inertia::render('pos/purchase', [
            'purchase' => $purchase?->load(['supplier:id,name', 'items.product:id,name,sku']),
            'products' => $editing ? Product::query()->where('is_active', true)->orderBy('name')->get(['id', 'name', 'sku', 'cost_price']) : [],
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
        $locked = Purchase::query()->lockForUpdate()->whereKey($purchase->getKey())->firstOrFail();

        if ($locked->status !== 'pending') {
            throw ValidationException::withMessages(['purchase' => 'Only pending purchase orders can be changed.']);
        }

        return $locked;
    }
}
