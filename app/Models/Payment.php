<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property CarbonInterface|null $paid_at
 * @property string $amount
 */
class Payment extends Model
{
    protected $fillable = [
        'sale_id',
        'cashier_shift_id',
        'cash_tendered',
        'change_given',
        'payment_method',
        'amount',
        'reference_number',
        'status',
        'paid_at',
    ];

    protected function casts(): array
    {
        return [
            'cash_tendered' => 'decimal:2',
            'change_given' => 'decimal:2',
            'amount' => 'decimal:2',
            'paid_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Sale, $this> */
    public function sale(): BelongsTo
    {
        return $this->belongsTo(Sale::class);
    }
}
