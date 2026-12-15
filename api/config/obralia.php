<?php

/*
| Parámetros propios de Obralia. Los de negocio por empresa viven en la tabla `parameters`
| (ver App\Support\ParameterCatalog); aquí solo va lo que depende del despliegue.
*/

return [

    'version' => env('OBRALIA_VERSION', '0.12.0'),

    'security' => [
        // Tokens: acceso corto en memoria del cliente, refresh rotativo en cookie httpOnly.
        'access_ttl_minutes' => (int) env('AUTH_ACCESS_TTL', 15),
        'refresh_ttl_hours' => (int) env('AUTH_REFRESH_TTL', 8),
        'idle_timeout_minutes' => (int) env('AUTH_IDLE_TIMEOUT', 30),
        'refresh_cookie' => 'obralia_rt',
        'refresh_cookie_secure' => (bool) env('AUTH_COOKIE_SECURE', env('APP_ENV') === 'production'),

        // OTP por correo
        'otp_ttl_minutes' => 5,
        'otp_max_attempts' => 3,

        // Fuerza bruta
        'max_failed_logins' => 5,
        'lockout_minutes' => 15,
        'ip_attempts_per_minute' => (int) env('AUTH_IP_PER_MINUTE', 10),

        // Política de contraseñas
        'password_min_length' => 10,
        'password_history' => 5,
    ],

    'admin' => [
        'email' => env('ADMIN_EMAIL', 'admin@obralia.local'),
        'initial_password' => env('ADMIN_INITIAL_PASSWORD'),
    ],

    'rates' => [
        // Orden de consulta. bcv: tasa oficial (bcv.org.ve). dolarapi: respaldo de la oficial (ve.dolarapi.com).
        'providers' => array_filter(array_map('trim', explode(',', env('RATES_PROVIDERS', 'bcv,dolarapi')))),
        'verify_ssl' => filter_var(env('RATES_VERIFY_SSL', true), FILTER_VALIDATE_BOOL),
        // El servidor del BCV no envía su certificado intermedio; la imagen trae un bundle que lo incluye.
        'ca_bundle' => env('RATES_CA_BUNDLE', is_file('/usr/local/share/obralia-ca-bundle.pem') ? '/usr/local/share/obralia-ca-bundle.pem' : null),
        'timeout' => 20,
        'bcv_url' => env('RATES_BCV_URL', 'https://www.bcv.org.ve/'),
        'dolarapi_url' => env('RATES_DOLARAPI_URL', 'https://ve.dolarapi.com/v1/dolares'),
        // Horas en que el programador consulta las tasas (hora de Caracas).
        'schedule' => ['08:30', '13:30', '17:30'],
    ],
];
