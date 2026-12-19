<?php

declare(strict_types=1);

use App\Core\Env;

$isTest = Env::get('APP_ENV') === 'testing';

return [
    // Coste de Argon2id (más ligero en pruebas automatizadas para no ralentizar la suite).
    'argon2' => [
        'memory_cost' => $isTest ? 16384 : PASSWORD_ARGON2_DEFAULT_MEMORY_COST,
        'time_cost' => $isTest ? 2 : PASSWORD_ARGON2_DEFAULT_TIME_COST,
        'threads' => 1,
    ],

    // Longitud mínima de contraseña para usuarios y administradores.
    'password_min_length' => 10,

    // Bloqueo tras intentos fallidos de inicio de sesión.
    'max_login_attempts' => (int) Env::get('AUTH_MAX_ATTEMPTS', '5'),
    'lockout_seconds' => (int) Env::get('AUTH_LOCKOUT_SECONDS', '900'), // 15 min

    // Límite general de peticiones sensibles por IP (acceso, registro, recuperación).
    'ip_max_attempts' => (int) Env::get('AUTH_IP_MAX_ATTEMPTS', '15'),
    'ip_window_seconds' => (int) Env::get('AUTH_IP_WINDOW_SECONDS', '900'),

    // Caducidad de tokens (segundos).
    'email_token_ttl' => 86400, // 24 horas
    'reset_token_ttl' => 3600,  // 1 hora

    // Proveedores OAuth preparados para etapas futuras (vacío en fase 2).
    'oauth_providers' => [],
];
