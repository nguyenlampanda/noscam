<?php

return [
    'preflight_enabled' => env(
        'SOCIAL_FUNDING_PREFLIGHT_ENABLED',
        false
    ),

    'price_max_age_minutes' => 10,
];
