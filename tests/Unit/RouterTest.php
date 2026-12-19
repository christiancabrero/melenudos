<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Core\HttpException;
use App\Core\Router;
use Tests\TestCase;

final class RouterTest extends TestCase
{
    private function router(): Router
    {
        $r = new Router();
        $h = static fn() => 'x';
        $r->get('/', $h);
        $r->get('/albumes', $h);
        $r->get('/albumes/{id:\d+}', $h);
        $r->get('/artistas/{slug}/discos/{n:\d+}', $h);
        $r->post('/albumes', $h);
        $r->get('/archivo.v1', $h);
        return $r;
    }

    public function testMatchesStaticAndParams(): void
    {
        $r = $this->router();
        [, $p] = $r->dispatch('GET', '/albumes/42');
        $this->assertSame(['id' => '42'], $p);
        [, $p] = $r->dispatch('GET', '/artistas/pink-floyd/discos/3');
        $this->assertSame(['slug' => 'pink-floyd', 'n' => '3'], $p);
        [$route] = $r->dispatch('GET', '/');
        $this->assertSame('/', $route->path);
    }

    public function testConstraintRejectsNonMatching(): void
    {
        $this->expectException(HttpException::class);
        $this->expectExceptionCode(404);
        $this->router()->dispatch('GET', '/albumes/abc');
    }

    public function testDotsAreLiteral(): void
    {
        $r = $this->router();
        $r->dispatch('GET', '/archivo.v1');
        $this->expectException(HttpException::class);
        $r->dispatch('GET', '/archivoXv1');
    }

    public function testMethodNotAllowedReportsAllow(): void
    {
        try {
            $this->router()->dispatch('DELETE', '/albumes');
            $this->fail('debía lanzar 405');
        } catch (HttpException $e) {
            $this->assertSame(405, $e->status);
            $this->assertSame('GET, POST, HEAD', $e->headers['Allow']);
        }
    }

    public function testHeadResolvesAsGet(): void
    {
        [$route] = $this->router()->dispatch('HEAD', '/albumes');
        $this->assertContains('GET', $route->methods);
    }

    public function testNotFound(): void
    {
        try {
            $this->router()->dispatch('GET', '/no-existe');
            $this->fail();
        } catch (HttpException $e) {
            $this->assertSame(404, $e->status);
        }
    }

    public function testGroupsApplyPrefixAndMiddlewareAndNest(): void
    {
        $r = new Router();
        $h = static fn() => 'x';
        $r->group(['prefix' => '/admin', 'middleware' => ['A']], function (Router $r) use ($h) {
            $r->get('/usuarios', $h, ['B']);
            $r->group(['prefix' => '/ajustes', 'middleware' => ['C']], function (Router $r) use ($h) {
                $r->get('/', $h);
            });
        });
        $r->get('/fuera', $h);

        [$a] = $r->dispatch('GET', '/admin/usuarios');
        $this->assertSame(['A', 'B'], $a->middleware);
        [$b] = $r->dispatch('GET', '/admin/ajustes');
        $this->assertSame(['A', 'C'], $b->middleware);
        [$c] = $r->dispatch('GET', '/fuera');
        $this->assertSame([], $c->middleware, 'el grupo no se filtra fuera de su ámbito');
    }
}
