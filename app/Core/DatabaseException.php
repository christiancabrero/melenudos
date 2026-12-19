<?php

declare(strict_types=1);

namespace App\Core;

/** Error de acceso a base de datos que no arrastra credenciales en su traza. */
final class DatabaseException extends \RuntimeException
{
}
