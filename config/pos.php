<?php

return [
    'store' => env('POS_STORE_NAME', 'Counterline'),
    'currency' => env('POS_CURRENCY', 'USD'),
    // Basis points: 600 is 6%.
    'tax_basis_points' => (int) env('POS_TAX_BASIS_POINTS', 0),
    'trusted_proxies' => env('POS_TRUSTED_PROXIES'),
    'demo_password' => env('POS_DEMO_PASSWORD'),
    'demo' => (bool) env('POS_DEMO', false),
];
