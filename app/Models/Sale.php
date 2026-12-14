<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Support\Facades\Gate;

/**
 * @property int $user_id
 * @property int|null $cashier_shift_id
 * @property string|null $checkout_fingerprint
 * @property string $status
 */
class Sale extends Model
{
    protected $fillable = [
        'user_id',
        'customer_id',
        'cashier_shift_id',
        'checkout_key',
        'checkout_fingerprint',
        'currency',
        'reversed_at',
        'reversed_by',
        'reversal_reason',
        'invoice_number',
        'subtotal',
        'discount_amount',
        'tax_amount',
        'total_amount',
        'status',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'reversed_at' => 'datetime',
            'subtotal' => 'decimal:2',
            'discount_amount' => 'decimal:2',
            'tax_amount' => 'decimal:2',
            'total_amount' => 'decimal:2',
        ];
    }

    /** @param Builder<Sale> $query */
    public function scopeVisibleTo(Builder $query, User $user): void
    {
        Gate::forUser($user)->authorize('viewAny', self::class);

        if (! $user->canViewAllCashierRecords()) {
            $query->where($this->qualifyColumn('user_id'), $user->id);
        }
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<CashierShift, $this> */
    public function shift(): BelongsTo
    {
        return $this->belongsTo(CashierShift::class, 'cashier_shift_id');
    }

    /** @return BelongsTo<Customer, $this> */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    /** @return HasMany<SaleItem, $this> */
    public function items(): HasMany
    {
        return $this->hasMany(SaleItem::class);
    }

    /** @return MorphMany<InventoryMovement, $this> */
    public function restocks(): MorphMany
    {
        return $this->morphMany(InventoryMovement::class, 'reference')
            ->whereIn('type', ['refunded', 'cancelled'])->where('quantity', '>', 0);
    }

    /** @return HasMany<Payment, $this> */
    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }
}
