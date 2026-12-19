<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Core\HttpException;
use App\Core\Request;
use Tests\TestCase;

final class RequestTest extends TestCase
{
    public function testPathNormalization(): void
    {
        $this->assertSame('/', (new Request('GET', '/?a=1'))->path());
        $this->assertSame('/', (new Request('GET', '?x=1'))->path());
        $this->assertSame('/albumes', (new Request('GET', '/albumes/?x=1'))->path());
        $this->assertSame('/a/b', (new Request('GET', '//a//b'))->path());
        $this->assertSame('/canción uno', (new Request('GET', '/canci%C3%B3n%20uno'))->path());
    }

    public function testHeadersAndFlags(): void
    {
        $r = new Request('post', '/x', [], [], [
            'HTTP_X_MELENUDOS_PARTIAL' => '1',
            'HTTP_ACCEPT' => 'application/json',
            'CONTENT_TYPE' => 'application/json',
            'REMOTE_ADDR' => '10.0.0.5',
            'HTTPS' => 'on',
        ]);
        $this->assertSame('POST', $r->method());
        $this->assertTrue($r->isPartial());
        $this->assertTrue($r->wantsJson());
        $this->assertTrue($r->isJson());
        $this->assertTrue($r->isSecure());
        $this->assertSame('10.0.0.5', $r->ip());
        $this->assertSame('application/json', $r->header('Content-Type'));
    }

    public function testSecureViaForwardedProto(): void
    {
        $this->assertTrue((new Request('GET', '/', [], [], ['HTTP_X_FORWARDED_PROTO' => 'https']))->isSecure());
        $this->assertFalse((new Request('GET', '/', [], [], ['HTTPS' => 'off']))->isSecure());
        $this->assertFalse((new Request('GET', '/'))->isSecure());
    }

    public function testPartialRequestDoesNotWantJsonJustBecauseAjax(): void
    {
        $r = new Request('GET', '/x', [], [], ['HTTP_X_REQUESTED_WITH' => 'XMLHttpRequest', 'HTTP_X_MELENUDOS_PARTIAL' => '1']);
        $this->assertFalse($r->wantsJson());
        $this->assertTrue((new Request('GET', '/api/tracks'))->wantsJson());
    }

    public function testInputFromFormAndJson(): void
    {
        $form = new Request('POST', '/x', ['q' => 'a'], ['name' => 'n']);
        $this->assertSame('n', $form->input('name'));
        $this->assertSame('a', $form->query('q'));

        $json = new Request('POST', '/x', [], [], ['CONTENT_TYPE' => 'application/json'], [], '{"title":"Hola","n":3}');
        $this->assertSame('Hola', $json->input('title'));
        $this->assertSame(3, $json->input('n'));
    }

    public function testInvalidJsonIs400(): void
    {
        $r = new Request('POST', '/x', [], [], ['CONTENT_TYPE' => 'application/json'], [], '{no json');
        $this->expectException(HttpException::class);
        $this->expectExceptionCode(400);
        $r->json();
    }

    public function testOriginIgnoresMaliciousHost(): void
    {
        $ok = new Request('GET', '/', [], [], ['HTTP_HOST' => 'musica.melenudos.com', 'HTTPS' => 'on']);
        $this->assertSame('https://musica.melenudos.com', $ok->origin());
        $bad = new Request('GET', '/', [], [], ['HTTP_HOST' => "evil.com/\r\nX: y"]);
        $this->assertSame('http://localhost', $bad->origin());
    }

    public function testRouteParamsAndAttributes(): void
    {
        $r = new Request('GET', '/');
        $r->setAttribute('route_params', ['id' => '9']);
        $r->setAttribute('user', 'x');
        $this->assertSame('9', $r->param('id'));
        $this->assertNull($r->param('otro'));
        $this->assertSame('x', $r->attribute('user'));
    }
}
