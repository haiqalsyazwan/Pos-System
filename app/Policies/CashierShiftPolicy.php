<?php

namespace App\Policies;

use App\Models\CashierShift;
use App\Models\User;

class CashierShiftPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('view cashier shifts');
    }

    public function view(User $user, CashierShift $shift): bool
    {
        return $this->viewAny($user)
            && ($user->id === $shift->user_id || $user->canViewAllCashierRecords());
    }

    public function create(User $user): bool
    {
        return $user->can('open cashier shifts');
    }

    public function close(User $user, CashierShift $shift): bool
    {
        return $user->can('close cashier shifts')
            && ($user->id === $shift->user_id || $user->hasRole('Admin', 'web'));
    }
}
