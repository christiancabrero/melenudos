<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Core\Csrf;
use App\Core\Request;
use App\Core\RequestContext;
use App\Core\Session;
use Tests\TestCase;

final class SessionCsrfTest extends TestCase
{
    private int $now = 1_000_000;

    private function session(array $cfg = []): Session
    {
        $ctx = new RequestContext();
        $ctx->set(new Request('GET', '/'));
        return new Session($cfg + ['idle_timeout' => 100, 'absolute_timeout' => 1000], $ctx, false, fn() => $this->now);
    }

    public function testSetGetForgetPull(): void
    {
        $s = $this->session();
        $this->assertFalse($s->has('k'));
        $s->set('k', 'v');
        $this->assertSame('v', $s->get('k'));
        $this->assertSame('v', $s->pull('k'));
        $this->assertNull($s->get('k'));
    }

    public function testIdleTimeoutDiscardsData(): void
    {
        $s = $this->session();
        $s->set('user', 7);
        $this->now += 50;
        $s->checkExpiry();
        $this->assertSame(7, $s->get('user'), 'dentro del límite de inactividad');
        $this->now += 101;
        $s->checkExpiry();
        $this->assertNull($s->get('user'), 'tras la inactividad se descarta');
    }

    public function testAbsoluteTimeoutDiscardsEvenIfActive(): void
    {
        $s = $this->session(['idle_timeout' => 500, 'absolute_timeout' => 600]);
        $s->set('user', 7);
        for ($i = 0; $i < 5; $i++) { // actividad constante cada 100 s
            $this->now += 100;
            $s->checkExpiry();
        }
        $this->assertSame(7, $s->get('user'));
        $this->now += 101; // 601 s desde el inicio
        $s->checkExpiry();
        $this->assertNull($s->get('user'));
    }

    public function testIsActiveReflectsCookie(): void
    {
        $ctx = new RequestContext();
        $ctx->set(new Request('GET', '/'));
        $this->assertFalse((new Session(['name' => 'sid'], $ctx, false))->isActive());
        $ctx->set(new Request('GET', '/', [], [], [], ['sid' => 'abc']));
        $this->assertTrue((new Session(['name' => 'sid'], $ctx, false))->isActive());
    }

    public function testCsrfTokenValidation(): void
    {
        $session = $this->session();
        $csrf = new Csrf($session);
        $token = $csrf->token();
        $this->assertSame(64, strlen($token));
        $this->assertSame($token, $csrf->token(), 'estable dentro de la sesión');

        $byField = new Request('POST', '/x', [], [Csrf::FIELD => $token]);
        $byHeader = new Request('POST', '/x', [], [], ['HTTP_X_CSRF_TOKEN' => $token]);
        $wrong = new Request('POST', '/x', [], [Csrf::FIELD => str_repeat('a', 64)]);
        $none = new Request('POST', '/x');

        $this->assertTrue($csrf->validate($byField));
        $this->assertTrue($csrf->validate($byHeader));
        $this->assertFalse($csrf->validate($wrong));
        $this->assertFalse($csrf->validate($none));
    }

    public function testCsrfFailsWithoutSessionToken(): void
    {
        $csrf = new Csrf($this->session());
        $this->assertFalse($csrf->validate(new Request('POST', '/x', [], [Csrf::FIELD => 'x'])));
    }

    public function testRotateInvalidatesOldToken(): void
    {
        $csrf = new Csrf($this->session());
        $old = $csrf->token();
        $csrf->rotate();
        $this->assertNotSame($old, $csrf->token());
        $this->assertFalse($csrf->validate(new Request('POST', '/x', [], [Csrf::FIELD => $old])));
    }
}
