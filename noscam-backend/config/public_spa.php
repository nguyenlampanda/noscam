<?php

return [
    'path' => env(
        'PUBLIC_SPA_PATH',
        env('APP_ENV', 'production') === 'local'
            ? base_path('../noscam-frontend/dist/spa.html')
            : '/var/www/noscam/frontend/spa.html'
    ),
];
