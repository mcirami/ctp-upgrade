<?php

return [
    // Closed unless this specific network explicitly opts in.
    'enabled' => filter_var(env('PUBLIC_SIGNUP_ENABLED', false), FILTER_VALIDATE_BOOLEAN),
    'site_key' => env('TURNSTILE_SITE_KEY', ''),
    'secret_key' => env('TURNSTILE_SECRET_KEY', ''),
    'hostnames' => ['stats.moneylovers.com', 'moneylovers.com', 'www.moneylovers.com'],
];
