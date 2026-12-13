<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Customer extends Model
{
    protected $fillable = [
        'customer_code',
        'name',
        'email',
        'phone',
        'address',
        'is_active',
    ];

    protected $hidden = ['phone_digits'];

    public static function phoneDigits(string $phone): string
    {
        return preg_replace('/[^0-9]+/', '', $phone) ?? '';
    }

    /** @return Attribute<string|null, string|null> */
    protected function phone(): Attribute
    {
        return Attribute::set(function (?string $phone): array {
            $digits = self::phoneDigits($phone ?? '');

            return ['phone' => $phone, 'phone_digits' => $digits !== '' ? $digits : null];
        });
    }

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
        ];
    }

    /** @return HasMany<Sale, $this> */
    public function sales(): HasMany
    {
        return $this->hasMany(Sale::class);
    }
}
