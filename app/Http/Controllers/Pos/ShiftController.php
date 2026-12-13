<?php

namespace App\Http\Controllers\Pos;

use App\Http\Controllers\Controller;
use App\Models\CashierShift;
use App\Models\Payment;
use App\Models\Register;
use App\Models\User;
use App\Services\Money;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class ShiftController extends Controller
{
    public function index(Request $request): Response
    {
        /** @var User $user */
        $user = $request->user();

        $shifts = CashierShift::query()->visibleTo($user)->with(['register:id,name', 'user:id,name'])
            ->latest('opened_at')->paginate(20)->withQueryString();
        $current = CashierShift::query()->with('register:id,name')
            ->where('user_id', $user->id)->where('status', 'open')->first();

        return Inertia::render('pos/shifts', [
            'shifts' => $shifts,
            'current' => $current,
            'registers' => $user->can('open cashier shifts') ? Register::query()->where('is_active', true)
                ->whereDoesntHave('cashierShifts', fn ($query) => $query->where('status', 'open'))
                ->orderBy('name')->get(['id', 'name', 'location']) : [],
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        Gate::authorize('create', CashierShift::class);
        $data = $request->validate([
            'register_id' => ['required', 'integer'],
            'opening_cash' => ['required', 'numeric', 'decimal:0,2', 'between:0,99999999.99'],
            'go_to_checkout' => ['sometimes', 'boolean'],
        ]);
        /** @var User $user */
        $user = $request->user();

        DB::transaction(function () use ($data, $user): void {
            User::query()->whereKey($user->id)->lockForUpdate()->firstOrFail();
            Register::query()->whereKey($data['register_id'])->where('is_active', true)->lockForUpdate()->firstOrFail();

            if (CashierShift::query()->where('status', 'open')->where('user_id', $user->id)->exists()) {
                throw ValidationException::withMessages(['register_id' => 'You already have an open shift.']);
            }

            if (CashierShift::query()->where('status', 'open')->where('register_id', $data['register_id'])->exists()) {
                throw ValidationException::withMessages(['register_id' => 'This register is currently in use.']);
            }

            CashierShift::query()->create([
                'register_id' => $data['register_id'],
                'user_id' => $user->id,
                'opening_cash' => Money::decimal(Money::cents($data['opening_cash'])),
                'opened_at' => now(),
            ]);
        }, 3);

        return to_route($request->boolean('go_to_checkout') && $user->can('create sales') ? 'pos.checkout' : 'pos.shifts')
            ->with('notice', 'Register shift opened.');
    }

    public function close(Request $request, CashierShift $shift): RedirectResponse
    {
        Gate::authorize('close', $shift);
        $data = $request->validate([
            'closing_cash' => ['required', 'numeric', 'decimal:0,2', 'between:0,99999999.99'],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);

        DB::transaction(function () use ($data, $shift): void {
            $shift = CashierShift::query()->lockForUpdate()->whereKey($shift->getKey())->firstOrFail();

            if ($shift->status !== 'open') {
                throw ValidationException::withMessages(['closing_cash' => 'This shift is already closed.']);
            }

            $counted = Money::cents($data['closing_cash']);
            $cash = Payment::query()->where('cashier_shift_id', $shift->getKey())->where('payment_method', 'cash')
                ->pluck('amount')->sum(fn ($amount) => Money::cents($amount));
            $expected = Money::cents($shift->opening_cash) + $cash;
            $difference = $counted - $expected;

            if (abs($expected) > Money::MAX || abs($difference) > Money::MAX) {
                throw ValidationException::withMessages(['closing_cash' => 'The shift totals exceed the reconciliation limit.']);
            }

            $shift->update([
                'closing_cash' => Money::decimal($counted),
                'expected_cash' => Money::decimal($expected),
                'cash_difference' => Money::decimal($difference),
                'status' => 'closed',
                'closed_at' => now(),
                'notes' => $data['notes'] ?? null,
            ]);
        }, 3);

        return to_route('pos.shifts')->with('notice', 'Shift closed. Cash reconciliation saved.');
    }
}
