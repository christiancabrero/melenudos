<?php

declare(strict_types=1);

namespace App\Core;

/**
 * Filtro por el que pasa una petición antes (y su respuesta después) de llegar al controlador.
 * Llama a `$next($request)` para continuar la cadena, o devuelve una respuesta para cortarla.
 */
interface Middleware
{
    public function handle(Request $request, callable $next): Response;
}
