<?php

declare(strict_types=1);

/**
 * Funciones globales para PLANTILLAS. Mantenerlas al mínimo: la lógica va en servicios.
 */

if (!function_exists('asset')) {
    /**
     * URL de un recurso estático de `public/assets/` con versión (`?v=mtime`) para que
     * el navegador lo recargue solo cuando cambia. Ruta relativa al dominio: funciona
     * igual en melenudos.com, musica.melenudos.com o localhost.
     */
    function asset(string $path): string
    {
        $path = ltrim($path, '/');
        $file = dirname(__DIR__, 2) . '/public/assets/' . $path;
        $v = is_file($file) ? (string) filemtime($file) : '0';
        return '/assets/' . $path . '?v=' . $v;
    }
}
