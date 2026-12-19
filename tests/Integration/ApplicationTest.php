<?php

declare(strict_types=1);

namespace Tests\Integration;

use App\Core\Application;
use App\Core\Csrf;
use App\Core\Env;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use Tests\TestCase;

/**
 * Ciclo completo de petición dentro del proceso (sin servidor web):
 * router → middleware → controlador → plantillas → cabeceras → manejo de errores.
 */
final class ApplicationTest extends TestCase
{
    private string $storage;

    private function app(): Application
    {
        $this->storage = $this->tmpDir();
        foreach (['logs', 'sessions', 'covers', 'transcodes'] as $d) {
            mkdir($this->storage . '/' . $d);
        }
        Env::set('STORAGE_PATH', $this->storage);
        Env::set('LIBRARY_PATH', $this->storage); // existe

        return Application::create(dirname(__DIR__, 2), ['register_errors' => false, 'session_native' => false]);
    }

    private function get(Application $app, string $uri, array $server = []): Response
    {
        return $app->handle(new Request('GET', $uri, [], [], $server));
    }

    public function testHomeRendersFullPageWithLayoutAndPlayer(): void
    {
        $r = $this->get($this->app(), '/');
        $this->assertSame(200, $r->status());
        $html = $r->body();
        $this->assertStringContainsString('<!DOCTYPE html>', $html);
        $this->assertStringContainsString('id="player-bar"', $html);
        $this->assertStringContainsString('id="app-content"', $html);
        $this->assertStringContainsString('Estado del sistema', $html);
        $this->assertStringContainsString('<title>Inicio · Melenudos</title>', $html);
        $this->assertStringNotContainsString('csrf-token', $html, 'un anónimo no genera sesión ni token');
    }

    public function testPartialRequestReturnsOnlyFragmentWithTitleHeader(): void
    {
        $r = $this->get($this->app(), '/biblioteca', ['HTTP_X_MELENUDOS_PARTIAL' => '1']);
        $this->assertSame(200, $r->status());
        $this->assertStringNotContainsString('<html', $r->body());
        $this->assertStringNotContainsString('player-bar', $r->body());
        $this->assertStringContainsString('Biblioteca', $r->body());
        $this->assertSame('Biblioteca%20%C2%B7%20Melenudos', $r->getHeader('X-Page-Title'));
        $this->assertSame('/biblioteca', $r->getHeader('X-Page-Path'));
    }

    public function testEveryNavigationSectionResolves(): void
    {
        $app = $this->app();
        foreach ($app->config()->get('navigation') as $item) {
            $r = $this->get($app, $item['path']);
            if (($item['group'] ?? 'main') === 'account') {
                $this->assertSame(302, $r->status(), $item['path']);
                $this->assertStringStartsWith('/acceso', (string) $r->getHeader('Location'));
            } else {
                $this->assertSame(200, $r->status(), $item['path']);
                $this->assertStringContainsString($item['label'], $r->body());
            }
        }
    }

    public function testSecurityHeadersOnEveryResponseIncludingErrors(): void
    {
        $app = $this->app();
        foreach (['/', '/health', '/no-existe'] as $uri) {
            $r = $this->get($app, $uri);
            $this->assertStringContainsString("script-src 'self'", (string) $r->getHeader('Content-Security-Policy'), $uri);
            $this->assertSame('nosniff', $r->getHeader('X-Content-Type-Options'), $uri);
            $this->assertSame('SAMEORIGIN', $r->getHeader('X-Frame-Options'), $uri);
            $this->assertStringContainsString('X-Melenudos-Partial', (string) $r->getHeader('Vary'), $uri);
            $this->assertMatchesRegularExpression('/^[0-9a-f]{8}$/', (string) $r->getHeader('X-Request-Id'), $uri);
        }
        $this->assertNull($this->get($app, '/')->getHeader('Strict-Transport-Security'));
        $this->assertNotNull($this->get($app, '/', ['HTTPS' => 'on'])->getHeader('Strict-Transport-Security'));
    }

    public function testHealthEndpointExposesOnlyBooleans(): void
    {
        $r = $this->get($this->app(), '/health');
        $data = json_decode($r->body(), true);
        $this->assertSame(200, $r->status());
        $this->assertSame('ok', $data['status']);
        $this->assertSame(['database', 'storage', 'library', 'ffmpeg'], array_keys($data['checks']));
        foreach ($data['checks'] as $v) {
            $this->assertIsBool($v);
        }
        $this->assertStringNotContainsString($this->storage, $r->body(), 'no revela rutas');
    }

    public function testNotFoundHtmlAndJson(): void
    {
        $app = $this->app();
        $html = $this->get($app, '/nada');
        $this->assertSame(404, $html->status());
        $this->assertStringContainsString('No hemos encontrado', $html->body());

        $json = $app->handle(new Request('GET', '/api/nada', [], [], ['HTTP_ACCEPT' => 'application/json']));
        $this->assertSame(404, $json->status());
        $this->assertSame(404, json_decode($json->body(), true)['error']['status']);
    }

    public function testMethodNotAllowedSendsAllowHeader(): void
    {
        $app = $this->app();
        $r = $app->handle(new Request('DELETE', '/health'));
        $this->assertSame(405, $r->status());
        $this->assertSame('GET, HEAD', $r->getHeader('Allow'));
    }

    public function testUnsafeMethodWithoutCsrfIsForbiddenAndWithTokenPasses(): void
    {
        $app = $this->app();
        $app->router()->post('/__prueba', fn() => Response::text('hecho'));

        $r = $app->handle(new Request('POST', '/__prueba'));
        $this->assertSame(403, $r->status());
        $this->assertStringNotContainsString('hecho', $r->body());

        $token = $app->container()->get(Csrf::class)->token();
        $ok = $app->handle(new Request('POST', '/__prueba', [], [Csrf::FIELD => $token]));
        $this->assertSame(200, $ok->status());
        $this->assertSame('hecho', $ok->body());

        $hdr = $app->handle(new Request('POST', '/__prueba', [], [], ['HTTP_X_CSRF_TOKEN' => $token]));
        $this->assertSame(200, $hdr->status());

        $bad = $app->handle(new Request('POST', '/__prueba', [], [Csrf::FIELD => 'falso']));
        $this->assertSame(403, $bad->status());
    }

    public function testSafeGetDoesNotStartSession(): void
    {
        $app = $this->app();
        $this->get($app, '/');
        $this->assertFalse($app->container()->get(Session::class)->isActive());
    }

    public function testUncaughtExceptionIsHiddenFromUserAndLogged(): void
    {
        $app = $this->app();
        $app->router()->get('/__boom', function () {
            throw new \RuntimeException('detalle-secreto-interno SELECT * FROM users');
        });

        $r = $this->get($app, '/__boom');
        $this->assertSame(500, $r->status());
        $this->assertStringNotContainsString('detalle-secreto', $r->body());
        $this->assertStringNotContainsString('SELECT', $r->body());
        $this->assertStringContainsString('Ha ocurrido un error inesperado', $r->body());

        $ref = $r->getHeader('X-Request-Id');
        $this->assertStringContainsString($ref, $r->body(), 'la página muestra la referencia');
        $log = (string) file_get_contents(glob($this->storage . '/logs/app-*.log')[0]);
        $this->assertStringContainsString("[{$ref}]", $log);
        $this->assertStringContainsString('detalle-secreto-interno', $log, 'el detalle SÍ queda en el log privado');
        $this->assertStringContainsString('/__boom', $log);
    }

    public function testErrorInJsonRequestReturnsJsonWithoutDetail(): void
    {
        $app = $this->app();
        $app->router()->get('/api/__boom', fn() => throw new \LogicException('privado'));
        $r = $app->handle(new Request('GET', '/api/__boom'));
        $this->assertSame(500, $r->status());
        $body = json_decode($r->body(), true);
        $this->assertSame(500, $body['error']['status']);
        $this->assertArrayNotHasKey('debug', $body['error']);
        $this->assertStringNotContainsString('privado', $r->body());
    }

    public function testPartialRedirectBecomes204WithLocationHeader(): void
    {
        $app = $this->app();
        $app->router()->get('/__ir', fn() => Response::redirect('/biblioteca'));

        $normal = $this->get($app, '/__ir');
        $this->assertSame(302, $normal->status());

        $partial = $this->get($app, '/__ir', ['HTTP_X_MELENUDOS_PARTIAL' => '1']);
        $this->assertSame(204, $partial->status());
        $this->assertSame('/biblioteca', $partial->getHeader('X-Melenudos-Location'));
    }

    public function testHandlerReturnTypesAreNormalized(): void
    {
        $app = $this->app();
        $app->router()->get('/__arr', fn() => ['a' => 1]);
        $app->router()->get('/__str', fn() => '<b>x</b>');
        $app->router()->get('/__bad', fn() => 42);
        $this->assertSame('{"a":1}', $this->get($app, '/__arr')->body());
        $this->assertSame('<b>x</b>', $this->get($app, '/__str')->body());
        $this->assertSame(500, $this->get($app, '/__bad')->status());
    }
}
