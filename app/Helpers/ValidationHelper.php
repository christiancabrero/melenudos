<?php

declare(strict_types=1);

namespace App\Helpers;

/**
 * Validación y normalización de entradas de formularios y peticiones.
 */
final class ValidationHelper
{
    public const USERNAME_PATTERN = '/^[a-zA-Z0-9](?:[a-zA-Z0-9_.-]{1,30}[a-zA-Z0-9])?$/';

    /**
     * Valida un nombre de usuario único (3–32 caracteres, letras/números/punto/guion/guion bajo).
     * Devuelve un mensaje de error o `null` si es válido.
     */
    public static function validateUsername(string $username): ?string
    {
        $username = trim($username);
        $len = mb_strlen($username);
        if ($len < 3 || $len > 32) {
            return 'El nombre de usuario debe tener entre 3 y 32 caracteres.';
        }
        if (!preg_match(self::USERNAME_PATTERN, $username)) {
            return 'El nombre de usuario solo puede contener letras, números, puntos y guiones, y debe empezar y terminar por letra o número.';
        }
        return null;
    }

    /**
     * Valida un correo electrónico. Devuelve mensaje de error o `null` si es válido.
     */
    public static function validateEmail(string $email): ?string
    {
        $email = trim($email);
        if ($email === '' || mb_strlen($email) > 190) {
            return 'Introduce una dirección de correo electrónico válida.';
        }
        if (preg_match('/[\r\n]/', $email) || filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            return 'El formato del correo electrónico no es válido.';
        }
        return null;
    }

    /**
     * Valida el nombre visible (2–80 caracteres, sin caracteres de control).
     */
    public static function validateDisplayName(string $name): ?string
    {
        $name = trim($name);
        $len = mb_strlen($name);
        if ($len < 2 || $len > 80) {
            return 'El nombre visible debe tener entre 2 y 80 caracteres.';
        }
        if (preg_match('/[\x00-\x1F\x7F]/u', $name)) {
            return 'El nombre visible contiene caracteres no permitidos.';
        }
        return null;
    }

    /**
     * Valida una contraseña nueva y su confirmación.
     */
    public static function validatePassword(string $password, string $confirm, int $minLength = 10): ?string
    {
        $len = mb_strlen($password);
        if ($len < $minLength) {
            return "La contraseña debe tener al menos {$minLength} caracteres.";
        }
        if ($len > 128) {
            return 'La contraseña no puede superar los 128 caracteres.';
        }
        if (!hash_equals($password, $confirm)) {
            return 'Las contraseñas no coinciden.';
        }
        return null;
    }

    /**
     * Valida que una ruta de redirección tras iniciar sesión sea estrictamente interna.
     */
    public static function safeRedirectPath(mixed $candidate, string $fallback = '/'): string
    {
        if (!is_string($candidate) || $candidate === '') {
            return $fallback;
        }
        if (!preg_match('#^/(?![/\\\\])#', $candidate) || preg_match('/[\r\n\x00-\x1F]/', $candidate)) {
            return $fallback;
        }
        if (str_starts_with($candidate, '/acceso') || str_starts_with($candidate, '/salir') || str_starts_with($candidate, '/instalacion')) {
            return $fallback;
        }
        return $candidate;
    }
}
