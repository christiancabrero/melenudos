<?php

declare(strict_types=1);

namespace App\Core;

use App\Middleware\AccessRestrictionMiddleware;
use App\Middleware\CsrfMiddleware;
use App\Middleware\HttpsEnforceMiddleware;
use App\Middleware\SetupMiddleware;
use Closure;
use Throwable;

/**
 * Arranque y ciclo de vida de la aplicación.
 *
 *   public/index.php           → Application::create($base)->run()
 *   scripts/**\/*.php (CLI)    → Application::create($base)->container()->get(...)
 *
 * Ciclo de una petición:
 *   Request → Router (404/405) → middleware global + de ruta → controlador → Response
 *   (cualquier excepción pasa por ErrorHandler) → cabeceras de seguridad → send()
 */
final class Application
{
    /** Middleware que se ejecuta en TODAS las rutas, antes del de cada ruta. */
    private const GLOBAL_MIDDLEWARE = [
        SetupMiddleware::class,
        HttpsEnforceMiddleware::class,
        AccessRestrictionMiddleware::class,
        CsrfMiddleware::class,
    ];

    private Container $container;
    private Config $config;
    private Router $router;

    /**
     * @param array{register_errors?:bool,session_native?:bool} $options
     *   `register_errors=false` y `session_native=false` se usan en las pruebas.
     */
    public static function create(string $basePath, array $options = []): self
    {
        return new self(rtrim($basePath, '/\\'), $options);
    }

    /** @param array{register_errors?:bool,session_native?:bool} $options */
    private function __construct(private readonly string $basePath, private readonly array $options)
    {
        Env::load($this->basePath . '/.env');
        $this->config = new Config($this->basePath . '/config', $this->basePath);

        // Zona horaria interna SIEMPRE UTC (ADR 0003). La presentación usa app.display_timezone.
        date_default_timezone_set('UTC');
        mb_internal_encoding('UTF-8');
        ini_set('display_errors', '0');
        ini_set('log_errors', '1');
        error_reporting(E_ALL);

        $this->container = new Container();
        $this->registerServices();

        $this->router = new Router();
        $this->container->instance(Router::class, $this->router);
        $routes = require $this->basePath . '/config/routes.php';
        $routes($this->router);

        if (($this->options['register_errors'] ?? true) === true) {
            $this->container->get(ErrorHandler::class)->register();
        }
    }

    public function container(): Container
    {
        return $this->container;
    }

    public function config(): Config
    {
        return $this->config;
    }

    public function router(): Router
    {
        return $this->router;
    }

    /** Atiende la petición real (SAPI) y envía la respuesta. */
    public function run(): void
    {
        $this->handle(Request::capture())->send();
    }

    /** Procesa una petición y devuelve la respuesta sin enviarla (también usado por las pruebas). */
    public function handle(Request $request): Response
    {
        $requestId = bin2hex(random_bytes(4));
        $logger = $this->container->get(Logger::class);
        $logger->setRequestId($requestId);
        $this->container->get(RequestContext::class)->set($request);

        try {
            $response = $this->process($request);
        } catch (Throwable $e) {
            $response = $this->container->get(ErrorHandler::class)->render($e, $request);
        }

        // La navegación interna no sigue redirecciones a ciegas: se las indicamos al cliente.
        if ($request->isPartial() && $response->isRedirect()) {
            $response = new Response('', 204, ['X-Melenudos-Location' => (string) $response->getHeader('Location')]);
        }

        $response->header('X-Request-Id', $requestId);
        return $this->container->get(SecurityHeaders::class)->apply($request, $response);
    }

    private function process(Request $request): Response
    {
        [$route, $params] = $this->router->dispatch($request->method(), $request->path());
        $request->setAttribute('route_params', $params);

        $core = function (Request $r) use ($route): Response {
            return $this->invoke($route, $r);
        };

        foreach (array_reverse(array_merge(self::GLOBAL_MIDDLEWARE, $route->middleware)) as $class) {
            $core = $this->wrap($class, $core);
        }
        return $core($request);
    }

    /** @param class-string<Middleware> $class */
    private function wrap(string $class, Closure $next): Closure
    {
        return function (Request $r) use ($class, $next): Response {
            $mw = $this->container->get($class);
            if (!$mw instanceof Middleware) {
                throw new \LogicException("{$class} no implementa Middleware.");
            }
            return $mw->handle($r, $next);
        };
    }

    private function invoke(Route $route, Request $request): Response
    {
        $handler = $route->handler;
        if (is_array($handler)) {
            [$class, $method] = $handler;
            $result = $this->container->get($class)->$method($request);
        } else {
            $result = $handler($request);
        }

        return match (true) {
            $result instanceof Response => $result,
            is_string($result) => Response::html($result),
            is_array($result) => Response::json($result),
            default => throw new \LogicException('El manejador de ruta debe devolver Response, string o array.'),
        };
    }

    private function registerServices(): void
    {
        $c = $this->container;
        $cfg = $this->config;

        $c->instance(Container::class, $c);
        $c->instance(Config::class, $cfg);
        $c->instance(RequestContext::class, new RequestContext());

        $c->singleton(Logger::class, fn() => new Logger(
            (string) $cfg->get('app.paths.logs'),
            (string) $cfg->get('app.log_level', 'info')
        ));

        $c->singleton(Database::class, fn() => new Database($cfg->get('database')));

        $c->singleton(View::class, fn() => new View($this->basePath . '/templates'));

        $c->singleton(Session::class, fn(Container $c) => new Session(
            (array) $cfg->get('session'),
            $c->get(RequestContext::class),
            ($this->options['session_native'] ?? true) === true
        ));

        $c->singleton(ErrorHandler::class, fn(Container $c) => new ErrorHandler(
            $c->get(Logger::class),
            $c->get(PageRenderer::class),
            (bool) $cfg->get('app.debug', false) && $cfg->get('app.env') === 'development'
        ));
    }
}
