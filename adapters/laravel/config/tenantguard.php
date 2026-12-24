<?php

return [
    'mode' => env('TENANTGUARD_MODE', 'ENFORCE'),
    'token' => env('TENANTGUARD_TOKEN'),
    'port' => (int) env('TENANTGUARD_PORT', 8787),
    'connect_ms' => (int) env('TENANTGUARD_CONNECT_MS', 50),
    'timeout_ms' => (int) env('TENANTGUARD_TIMEOUT_MS', 200),
];
