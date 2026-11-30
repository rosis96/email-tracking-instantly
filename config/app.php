<?php
declare(strict_types=1);

return [
    'name' => 'RevCadence Campaign OS',
    'version' => '1.0.0',
    // Never enable on a shared server: shows stack traces.
    'debug' => false,
    // Leave null to derive the base URL at runtime (works from any subdirectory).
    'base_url' => null,
    'session' => [
        'name' => 'rcos_sid',
        'idle_timeout_seconds' => 8 * 3600,
    ],
    'login' => [
        'max_attempts' => 5,
        'window_minutes' => 15,
        'lock_minutes' => 15,
    ],
    'password_min_length' => 10,
    'alerts_rerun_minutes' => 10,
    'health_cache_minutes' => 15,
];
