<?php

declare(strict_types=1);

namespace App\Core;

/**
 * Divide un script SQL en sentencias individuales.
 *
 * Respeta cadenas ('..', "..", `..`), comentarios (`-- `, `#`, `/* *\/`) y escapes con barra.
 * NO soporta `DELIMITER` (no se usan procedimientos almacenados en las migraciones).
 */
final class SqlStatementSplitter
{
    /** @return list<string> */
    public static function split(string $sql): array
    {
        $statements = [];
        $buf = '';
        $len = strlen($sql);
        $quote = null;

        for ($i = 0; $i < $len; $i++) {
            $c = $sql[$i];
            $n = $i + 1 < $len ? $sql[$i + 1] : '';

            if ($quote !== null) {
                $buf .= $c;
                if ($c === '\\' && $quote !== '`' && $n !== '') {
                    $buf .= $n;
                    $i++;
                } elseif ($c === $quote) {
                    if ($n === $quote) { // comilla duplicada = comilla literal
                        $buf .= $n;
                        $i++;
                    } else {
                        $quote = null;
                    }
                }
                continue;
            }

            if ($c === "'" || $c === '"' || $c === '`') {
                $quote = $c;
                $buf .= $c;
            } elseif ($c === '#' || ($c === '-' && $n === '-' && ($i + 2 >= $len || ctype_space($sql[$i + 2])))) {
                while ($i < $len && $sql[$i] !== "\n") {
                    $i++;
                }
                $buf .= "\n";
            } elseif ($c === '/' && $n === '*') {
                $end = strpos($sql, '*/', $i + 2);
                $i = $end === false ? $len : $end + 1;
                $buf .= ' ';
            } elseif ($c === ';') {
                self::push($statements, $buf);
                $buf = '';
            } else {
                $buf .= $c;
            }
        }
        self::push($statements, $buf);
        return $statements;
    }

    /** @param list<string> $list */
    private static function push(array &$list, string $stmt): void
    {
        $stmt = trim($stmt);
        if ($stmt !== '') {
            $list[] = $stmt;
        }
    }
}
