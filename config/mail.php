<?php

declare(strict_types=1);

use App\Core\Env;

return [
    'from' => (string) Env::get('MAIL_FROM', 'no-reply@melenudos.com'),
    'from_name' => (string) Env::get('MAIL_FROM_NAME', 'Melenudos'),

    // Transporte por defecto: 'sendmail'. Si se configura 'smtp' pero faltan datos
    // de servidor SMTP (o la conexión falla), MailService usa sendmail local como fallback.
    'transport' => strtolower((string) Env::get('MAIL_TRANSPORT', 'sendmail')),

    'sendmail_path' => (string) Env::get('SENDMAIL_PATH', ini_get('sendmail_path') ?: '/usr/sbin/sendmail -t -i'),

    'smtp' => [
        'host' => trim((string) Env::get('SMTP_HOST', '')),
        'port' => (int) Env::get('SMTP_PORT', '587'),
        'user' => (string) Env::get('SMTP_USER', ''),
        'pass' => (string) Env::get('SMTP_PASS', ''),
        'encryption' => strtolower((string) Env::get('SMTP_ENCRYPTION', 'tls')), // tls | ssl | none
        'timeout' => (int) Env::get('SMTP_TIMEOUT', '10'),
    ],
];
