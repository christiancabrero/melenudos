<?php

declare(strict_types=1);

namespace App\Models;

use DateTimeImmutable;
use DateTimeZone;

/** Un ajuste global (clave/valor). Objeto de valor inmutable. */
final class Setting
{
    public function __construct(
        public readonly string $key,
        public readonly ?string $value,
        public readonly DateTimeImmutable $updatedAt,
    ) {
    }

    /** @param array<string,mixed> $row fila de la tabla `settings` (fechas en UTC) */
    public static function fromRow(array $row): self
    {
        return new self(
            (string) $row['setting_key'],
            $row['setting_value'] === null ? null : (string) $row['setting_value'],
            new DateTimeImmutable((string) $row['updated_at'], new DateTimeZone('UTC'))
        );
    }
}
