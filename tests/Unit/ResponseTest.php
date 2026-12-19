<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Core\Response;
use Tests\TestCase;

final class ResponseTest extends TestCase
{
    public function testFactories(): void
    {
        $h = Response::html('<p>x</p>', 201);
        $this->assertSame(201, $h->status());
        $this->assertSame('text/html; charset=utf-8', $h->getHeader('content-type'));

        $j = Response::json(['a' => 'ñ']);
        $this->assertSame('{"a":"ñ"}', $j->body());
        $this->assertSame('application/json; charset=utf-8', $j->getHeader('Content-Type'));
    }

    public function testHeadersAreCaseInsensitiveAndReplaced(): void
    {
        $r = new Response();
        $r->header('X-Test', '1')->header('x-test', '2');
        $this->assertSame('2', $r->getHeader('X-TEST'));
        $this->assertCount(1, $r->headers());
        $this->assertSame('2', array_values($r->headers())[0]);
    }

    public function testRejectsHeaderInjection(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        (new Response())->header('X-A', "ok\r\nSet-Cookie: x=1");
    }

    public function testRedirectOnlyLocalPaths(): void
    {
        $r = Response::redirect('/biblioteca?x=1');
        $this->assertTrue($r->isRedirect());
        $this->assertSame('/biblioteca?x=1', $r->getHeader('Location'));

        foreach (['https://evil.com', '//evil.com', '/\\evil.com', 'javascript:alert(1)', "/ok\r\nX: y", ''] as $bad) {
            try {
                Response::redirect($bad);
                $this->fail("Debía rechazar: " . json_encode($bad));
            } catch (\InvalidArgumentException) {
                $this->addToAssertionCount(1);
            }
        }
    }
}
