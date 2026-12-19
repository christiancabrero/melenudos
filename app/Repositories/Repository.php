<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Core\Database;

/**
 * Base de los repositorios: el ÚNICO lugar donde se escribe SQL.
 * Devuelven modelos (objetos), nunca filas crudas, y siempre usan consultas preparadas.
 */
abstract class Repository
{
    public function __construct(protected readonly Database $db)
    {
    }

    protected function hasTable(string $table): bool
    {
        return $this->db->hasTable($table);
    }
}
