<?php

namespace App\Policies;

use App\Models\Sale;
use App\Models\User;

class SalePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('view sales');
    }

    public function view(User $user, Sale $sale): bool
    {
        return $this->viewAny($user) && $this->canAccessSale($user, $sale);
    }

    public function create(User $user): bool
    {
        return $user->can('create sales');
    }

    public function cancel(User $user, Sale $sale): bool
    {
        return $user->can('cancel sales') && $this->canAccessSale($user, $sale);
    }

    public function refund(User $user, Sale $sale): bool
    {
        return $user->can('refund sales') && $this->canAccessSale($user, $sale);
    }

    private function canAccessSale(User $user, Sale $sale): bool
    {
        return $user->id === $sale->user_id || $user->canViewAllCashierRecords();
    }
}
