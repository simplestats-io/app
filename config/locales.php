<?php

return [
    'supported' => [
        'en' => ['label' => 'English', 'country' => 'GB'],
        'de' => ['label' => 'Deutsch', 'country' => 'DE'],
        'fr' => ['label' => 'Français', 'country' => 'FR'],
        'it' => ['label' => 'Italiano', 'country' => 'IT'],
        'es' => ['label' => 'Español', 'country' => 'ES'],
        'nl' => ['label' => 'Nederlands', 'country' => 'NL'],
    ],
    'default' => 'en',
    'public_paths' => ['/', '/login', '/register', '/forgot-password', '/reset-password', '/imprint', '/laravel-analytics', '/laravel-rust-analytics', '/laravel-go-analytics'],
];
