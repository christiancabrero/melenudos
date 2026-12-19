<?php

declare(strict_types=1);

namespace App\Services;

/**
 * Error de validación o autenticación mostrable al usuario.
 */
final class AuthException extends \RuntimeException
{
    /** @param array<string,string> $errors errores por campo */
    public function __construct(
        string $message,
        private readonly array $errors = [],
        int $code = 422,
    ) {
        parent::__construct($message, $code);
    }

    /** @return array<string,string> */
    public function errors(): array
    {
        return $this->errors;
    }
}
