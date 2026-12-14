<?php

namespace App\Http\Controllers\Pos;

use App\Http\Controllers\Controller;
use App\Models\CashierShift;
use App\Models\InventoryMovement;
use App\Models\Payment;
use App\Models\Product;
use App\Models\Sale;
use App\Models\User;
use App\Services\Money;
use App\Services\ProductSales;
use App\Services\StockLedger;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class OperationsController extends Controller
{
    public function dashboard(Request $request): Response
    {
        /** @var User $user */
        $user = $request->user();
        $today = today();
        $sales = $user->can('view sales') ? Sale::query()->visibleTo($user) : Sale::query()->whereRaw('1 = 0');
        $todaySales = (clone $sales)->where('created_at', '>=', $today)->where('status', 'completed');
        $payments = $user->can('view payments') ? $this->paymentQuery($user) : Payment::query()->whereRaw('1 = 0');
        $todayPayments = (clone $payments)->where('paid_at', '>=', $today);
        $lowStock = $user->can('view inventory') ? Product::query()->where('is_active', true)->doesntHave('recipeIngredients')->whereColumn('stock_quantity', '<=', 'minimum_stock') : null;

        $lastWeek = (clone $payments)->where('paid_at', '>=', $today->subDays(6))->get(['paid_at', 'amount'])
            ->groupBy(fn (Payment $payment) => $payment->paid_at?->toDateString() ?? '');
        $trend = [];

        for ($daysAgo = 6; $daysAgo >= 0; $daysAgo--) {
            $day = $today->subDays($daysAgo);
            $trend[] = [
                'day' => $day->format('D'),
                'amount' => $lastWeek->get($day->toDateString(), collect())->sum(fn (Payment $payment) => Money::cents($payment->amount)),
            ];
        }

        return Inertia::render('dashboard', [
            'date' => $today->format('l, F j'),
            'stats' => [
                'net' => Money::cents((clone $todayPayments)->sum('amount')),
                'sales' => (clone $todaySales)->count(),
                'cash' => Money::cents((clone $todayPayments)->where('payment_method', 'cash')->sum('amount')),
                'low' => $lowStock?->count(),
            ],
            'trend' => $trend,
            'recent' => $sales->with(['customer:id,name', 'user:id,name'])->latest('id')->limit(6)->get(),
            'lowStock' => $lowStock?->orderBy('stock_quantity')->limit(5)->get(['id', 'name', 'sku', 'stock_quantity', 'minimum_stock']),
            'shift' => CashierShift::query()->where('user_id', $user->id)->where('status', 'open')->with('register:id,name')->first(),
        ]);
    }

    public function sales(Request $request): Response
    {
        /** @var User $user */
        $user = $request->user();
        $query = Sale::query()->visibleTo($user)->with(['customer:id,name', 'user:id,name']);
        $search = trim($request->string('q')->substr(0, 100)->toString());

        if ($search !== '') {
            $query->where(function (Builder $query) use ($search): void {
                $query->where('invoice_number', 'like', "%{$search}%")
                    ->orWhereHas('customer', fn ($relation) => $relation->where('name', 'like', "%{$search}%"));
            });
        }

        return Inertia::render('pos/sales', [
            'sales' => $query->latest('id')->paginate(20)->withQueryString(),
            'filters' => ['q' => $search],
        ]);
    }

    public function sale(Sale $sale): Response
    {
        Gate::authorize('view', $sale);

        return Inertia::render('pos/receipt', [
            'sale' => $sale->load(['user:id,name', 'customer:id,name', 'shift.register:id,name', 'items.product:id,name,sku', 'payments']),
            'canCancel' => Gate::allows('cancel', $sale),
            'canRefund' => Gate::allows('refund', $sale),
        ]);
    }

    public function payments(Request $request): Response
    {
        /** @var User $user */
        $user = $request->user();

        return Inertia::render('pos/payments', [
            'payments' => $this->paymentQuery($user)->with('sale:id,invoice_number,currency')->latest('id')->paginate(20),
        ]);
    }

    public function updatePayment(Request $request, Payment $payment): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $payment = $this->paymentQuery($user)->whereKey($payment->getKey())->firstOrFail();
        $payment->update($request->validate(['reference_number' => ['nullable', 'string', 'max:100']]));

        return back()->with('notice', 'Payment reference saved.');
    }

    public function inventory(Request $request): Response
    {
        $search = trim($request->string('q')->substr(0, 100)->toString());
        $products = Product::query()->doesntHave('recipeIngredients');
        $wasteOnly = $request->boolean('waste');

        if ($search !== '') {
            $products->where(fn ($query) => $query->where('name', 'like', "%{$search}%")->orWhere('sku', 'like', "%{$search}%"));
        }

        return Inertia::render('pos/inventory', [
            'products' => $products->orderBy('name')->paginate(20)->withQueryString(),
            'activity' => InventoryMovement::query()->with(['product:id,name,ingredient_unit', 'user:id,name'])
                ->when($wasteOnly, fn ($query) => $query->where('type', 'waste'))->latest('id')
                ->paginate(10, ['*'], 'activity')->withQueryString(),
            'filters' => ['q' => $search, 'waste' => $wasteOnly],
        ]);
    }

    public function adjust(Request $request, Product $product, StockLedger $ledger): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $waste = $request->route('adjustment') === 'waste';
        $data = $request->validate([
            'quantity' => ['required', 'integer', $waste ? 'between:1,999999' : 'between:-999999,999999', 'not_in:0'],
            'reason' => ['required', 'string', 'max:500'],
        ]);

        DB::transaction(function () use ($product, $ledger, $data, $user, $waste): void {
            $locked = Product::query()->lockForUpdate()->whereKey($product->getKey())->firstOrFail();
            if ($locked->recipeIngredients()->exists()) {
                throw ValidationException::withMessages(['stock' => 'Record stock changes against the ingredients for this recipe.']);
            }

            $quantity = (int) $data['quantity'];
            $ledger->move($locked, $waste ? -$quantity : $quantity, $user->id, $waste ? 'waste' : 'adjustment', notes: $data['reason']);
        }, 3);

        return back()->with('notice', $waste ? 'Waste recorded.' : 'Stock adjustment recorded.');
    }

    public function reports(Request $request): Response
    {
        [$from, $to] = $this->dates($request);
        $query = $this->reportQuery($from, $to);
        $methods = (clone $query)->select('payment_method')->selectRaw('SUM(amount) as total, COUNT(*) as entries')
            ->groupBy('payment_method')->orderBy('payment_method')->get();
        $daily = (clone $query)->selectRaw('DATE(paid_at) as day, SUM(amount) as total, COUNT(*) as entries')
            ->groupBy('day')->orderBy('day')->get();

        return Inertia::render('pos/reports', [
            'from' => $from,
            'to' => $to,
            'methods' => $methods,
            'daily' => $daily,
            'net' => Money::cents((clone $query)->sum('amount')),
            'gross' => Money::cents((clone $query)->where('amount', '>=', 0)->sum('amount')),
            'reversed' => Money::cents((clone $query)->where('amount', '<', 0)->sum('amount')),
        ]);
    }

    public function productSales(Request $request, ProductSales $report): Response
    {
        [$from, $to] = $this->dates($request);
        $rows = $report->forPeriod($from, $to);
        $page = LengthAwarePaginator::resolveCurrentPage();
        $perPage = 25;
        $products = new LengthAwarePaginator(
            array_slice($rows, ($page - 1) * $perPage, $perPage), count($rows), $perPage, $page,
            ['path' => $request->url(), 'query' => ['from' => $from, 'to' => $to]],
        );

        return Inertia::render('pos/product-sales', [
            'from' => $from,
            'to' => $to,
            'products' => $products,
        ]);
    }

    public function exportProductSales(Request $request, ProductSales $report): StreamedResponse
    {
        [$from, $to] = $this->dates($request);

        return response()->streamDownload(function () use ($report, $from, $to): void {
            $output = fopen('php://output', 'w');

            if ($output === false) {
                return;
            }

            fputcsv($output, ['Product', 'SKU', 'Units sold', 'Units reversed', 'Net sales before tax', 'Product cost', 'Gross profit', 'Currency'], escape: '');

            foreach ($report->forPeriod($from, $to) as $row) {
                fputcsv($output, [
                    $this->csvText($row['name']),
                    $this->csvText($row['sku']),
                    $row['units'],
                    $row['reversed_units'],
                    Money::decimal($row['revenue_cents']),
                    $row['cost_cents'] === null ? '' : Money::decimal($row['cost_cents']),
                    $row['profit_cents'] === null ? '' : Money::decimal($row['profit_cents']),
                    $this->csvText($row['currency']),
                ], escape: '');
            }

            fclose($output);
        }, "product-sales-{$from}-{$to}.csv", ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    public function export(Request $request): StreamedResponse
    {
        [$from, $to] = $this->dates($request);

        return response()->streamDownload(function () use ($from, $to): void {
            $output = fopen('php://output', 'w');

            if ($output === false) {
                return;
            }

            fputcsv($output, ['Date', 'Payment ID', 'Method', 'Status', 'Signed amount', 'Currency'], escape: '');

            foreach ($this->reportQuery($from, $to)->with('sale:id,currency')->lazyById() as $payment) {
                fputcsv($output, [
                    $payment->paid_at?->toDateTimeString(),
                    $payment->getKey(),
                    $this->csvText($payment->payment_method),
                    $this->csvText($payment->status),
                    $payment->amount,
                    $this->csvText((string) ($payment->sale->currency ?? config('pos.currency'))),
                ], escape: '');
            }

            fclose($output);
        }, "payments-{$from}-{$to}.csv", ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /** @return Builder<Payment> */
    private function paymentQuery(User $user): Builder
    {
        $query = Payment::query();

        if (! $user->canViewAllCashierRecords()) {
            $query->whereHas('sale', fn (Builder $sale) => $sale->where('user_id', $user->id));
        }

        return $query;
    }

    /** @return Builder<Payment> */
    private function reportQuery(string $from, string $to): Builder
    {
        return Payment::query()->whereIn('status', ['completed', 'refunded', 'cancelled'])
            ->where('paid_at', '>=', $from.' 00:00:00')->where('paid_at', '<=', $to.' 23:59:59');
    }

    /** @return array{string, string} */
    private function dates(Request $request): array
    {
        $filters = $request->validate([
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d'],
        ]);
        $from = $filters['from'] ?? today()->startOfMonth()->toDateString();
        $to = $filters['to'] ?? today()->toDateString();

        if ($from > $to) {
            throw ValidationException::withMessages(['to' => 'The end date must be on or after the start date.']);
        }

        return [$from, $to];
    }

    private function csvText(string $value): string
    {
        return preg_match('/^\s*[=+@-]/', $value) ? "'".$value : $value;
    }
}
