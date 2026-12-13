<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Register extends Model
{
    protected $fillable = [
        'name',
        'code',
        'location',
        'is_active',
        'description',
    ];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
        ];
    }

    /** @return HasMany<CashierShift, $this> */
    public function cashierShifts(): HasMany
    {
        return $this->hasMany(CashierShift::class);
    }
}
