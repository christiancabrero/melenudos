<?php

declare(strict_types=1);

namespace App\Core;

/**
 * Enrutador. Registro:
 *
 *   $router->get('/albums/{id:\d+}', [AlbumController::class, 'show']);
 *   $router->group(['prefix' => '/admin', 'middleware' => [AdminOnly::class]], function (Router $r) {
 *       $r->post('/users', [AdminController::class, 'store']);
 *   });
 *
 * - `HEAD` se resuelve como `GET`.
 * - Ruta existente con método incorrecto → 405 con cabecera `Allow`.
 * - Ruta inexistente → 404.
 */
final class Router
{
    /** @var list<Route> */
    private array $routes = [];

    /** @var list<array{prefix:string,middleware:list<string>}> */
    private array $groups = [];

    /**
     * @param list<string>|string $methods
     * @param array{0:class-string,1:string}|\Closure $handler
     * @param list<class-string<Middleware>> $middleware
     */
    public function add(array|string $methods, string $path, array|\Closure $handler, array $middleware = []): Route
    {
        $prefix = '';
        $groupMw = [];
        foreach ($this->groups as $g) {
            $prefix .= $g['prefix'];
            $groupMw = array_merge($groupMw, $g['middleware']);
        }
        $full = $prefix . $path;
        $full = $full === '' ? '/' : ($full === '/' ? '/' : rtrim($full, '/'));

        $route = new Route((array) $methods, $full, $handler, array_merge($groupMw, $middleware));
        $this->routes[] = $route;
        return $route;
    }

    /** @param array{0:class-string,1:string}|\Closure $handler @param list<class-string<Middleware>> $mw */
    public function get(string $path, array|\Closure $handler, array $mw = []): Route
    {
        return $this->add('GET', $path, $handler, $mw);
    }

    /** @param array{0:class-string,1:string}|\Closure $handler @param list<class-string<Middleware>> $mw */
    public function post(string $path, array|\Closure $handler, array $mw = []): Route
    {
        return $this->add('POST', $path, $handler, $mw);
    }

    /** @param array{0:class-string,1:string}|\Closure $handler @param list<class-string<Middleware>> $mw */
    public function put(string $path, array|\Closure $handler, array $mw = []): Route
    {
        return $this->add('PUT', $path, $handler, $mw);
    }

    /** @param array{0:class-string,1:string}|\Closure $handler @param list<class-string<Middleware>> $mw */
    public function delete(string $path, array|\Closure $handler, array $mw = []): Route
    {
        return $this->add('DELETE', $path, $handler, $mw);
    }

    /**
     * @param array{prefix?:string,middleware?:list<class-string<Middleware>>} $attrs
     * @param callable(self):void $define
     */
    public function group(array $attrs, callable $define): void
    {
        $this->groups[] = [
            'prefix' => rtrim($attrs['prefix'] ?? '', '/'),
            'middleware' => $attrs['middleware'] ?? [],
        ];
        try {
            $define($this);
        } finally {
            array_pop($this->groups);
        }
    }

    /**
     * @return array{0:Route,1:array<string,string>} ruta y parámetros capturados
     * @throws HttpException 404 / 405
     */
    public function dispatch(string $method, string $path): array
    {
        $method = strtoupper($method);
        $lookup = $method === 'HEAD' ? 'GET' : $method;
        $allowed = [];

        foreach ($this->routes as $route) {
            if (!preg_match($route->regex, $path, $m)) {
                continue;
            }
            if (in_array($lookup, $route->methods, true)) {
                $params = array_filter($m, static fn($k) => is_string($k), ARRAY_FILTER_USE_KEY);
                return [$route, $params];
            }
            $allowed = array_merge($allowed, $route->methods);
        }

        if ($allowed !== []) {
            $allowed = array_values(array_unique(array_merge($allowed, in_array('GET', $allowed, true) ? ['HEAD'] : [])));
            throw new HttpException(405, '', ['Allow' => implode(', ', $allowed)]);
        }
        throw new HttpException(404);
    }

    /** @return list<Route> */
    public function routes(): array
    {
        return $this->routes;
    }
}
