<?php

namespace App\Http\Controllers\Pos;

use App\Http\Controllers\Controller;
use App\Models\Customer;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CheckoutCustomerController extends Controller
{
    private const FIELDS = ['id', 'name', 'phone', 'email'];

    public function index(Request $request): JsonResponse
    {
        $search = $request->string('q')->trim()->substr(0, 100)->toString();
        $phoneSearch = preg_match('/^[0-9\s+().\p{Pd}]+$/u', $search) === 1;
        $term = $phoneSearch ? Customer::phoneDigits($search) : $search;

        if (mb_strlen($term) < ($phoneSearch ? 3 : 2)) {
            return response()->json([], headers: ['Cache-Control' => 'private, no-store']);
        }

        $customers = Customer::query()->where('is_active', true);

        if ($phoneSearch) {
            $customers->whereLike('phone_digits', "%{$term}%")
                ->orderByRaw('CASE WHEN phone_digits = ? THEN 0 ELSE 1 END', [$term]);
        } else {
            $name = strtr($term, ['!' => '!!', '%' => '!%', '_' => '!_']);
            $customers->whereRaw("name LIKE ? ESCAPE '!'", ["%{$name}%"]);
        }

        return response()->json($customers->orderBy('name')->orderBy('id')->limit(10)->get(self::FIELDS),
            headers: ['Cache-Control' => 'private, no-store']);
    }

    public function show(int $customer): JsonResponse
    {
        $result = Customer::query()->whereKey($customer)->where('is_active', true)->firstOrFail(self::FIELDS);

        return response()->json($result, headers: ['Cache-Control' => 'private, no-store']);
    }
}
