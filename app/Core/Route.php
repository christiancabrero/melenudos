<?php

declare(strict_types=1);

namespace App\Core;

/** Una ruta registrada: método(s), patrón compilado, manejador y middleware. */
final class Route
{
    /** @var list<string> */
    public readonly array $methods;
    public readonly string $regex;

    /**
     * @param list<string> $methods
     * @param array{0:class-string,1:string}|\Closure $handler
     * @param list<class-string<Middleware>> $middleware
     */
    public function __construct(
        array $methods,
        public readonly string $path,
        public readonly array|\Closure $handler,
        public readonly array $middleware = [],
    ) {
        $this->methods = array_map('strtoupper', $methods);
        $this->regex = self::compile($path);
    }

    /**
     * `/albums/{id:\d+}/tracks` → `#^/albums/(?P<id>\d+)/tracks$#`
     * Sin patrón explícito un parámetro admite cualquier carácter salvo `/`.
     */
    private static function compile(string $path): string
    {
        $regex = '';
        $offset = 0;
        preg_match_all('#\{([A-Za-z_]\w*)(?::([^{}]+))?\}#', $path, $matches, PREG_SET_ORDER | PREG_OFFSET_CAPTURE);
        foreach ($matches as $m) {
            $start = $m[0][1];
            $regex .= preg_quote(substr($path, $offset, $start - $offset), '#');
            $pattern = isset($m[2]) && $m[2][0] !== '' ? $m[2][0] : '[^/]+';
            $regex .= '(?P<' . $m[1][0] . '>' . $pattern . ')';
            $offset = $start + strlen($m[0][0]);
        }
        $regex .= preg_quote(substr($path, $offset), '#');
        return '#^' . $regex . '$#u';
    }
}
