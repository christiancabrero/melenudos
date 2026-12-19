<?php

declare(strict_types=1);

namespace App\Core;

/**
 * Error HTTP «esperado» (404, 403, 405…). Se muestra al usuario con su mensaje
 * (que debe ser seguro) y no se registra como error del servidor.
 */
final class HttpException extends \RuntimeException
{
    /** @param array<string,string> $headers cabeceras a añadir a la respuesta (p. ej. `Allow`) */
    public function __construct(
        public readonly int $status,
        string $message = '',
        public readonly array $headers = [],
    ) {
        parent::__construct($message !== '' ? $message : self::defaultMessage($status), $status);
    }

    public static function defaultMessage(int $status): string
    {
        return match ($status) {
            400 => 'Petición no válida.',
            401 => 'Debes iniciar sesión.',
            403 => 'No tienes permiso para hacer esto.',
            404 => 'No hemos encontrado lo que buscas.',
            405 => 'Método no permitido.',
            413 => 'La petición es demasiado grande.',
            429 => 'Demasiadas peticiones. Inténtalo más tarde.',
            503 => 'Servicio no disponible temporalmente.',
            default => 'Ha ocurrido un error.',
        };
    }
}
