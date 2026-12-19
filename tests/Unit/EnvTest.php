<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Core\Env;
use Tests\TestCase;

final class EnvTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp(); // guarda el entorno real; tearDown() de la base lo restaura
        Env::reset();
    }

    public function testParseBasicAndComments(): void
    {
        $vars = Env::parse("# comentario\n\nA=1\nB = dos \nC=valor # comentario final\nD=\"con # almohadilla\"\nE='literal \\n'\nF=\n");
        $this->assertSame('1', $vars['A']);
        $this->assertSame('dos', $vars['B']);
        $this->assertSame('valor', $vars['C']);
        $this->assertSame('con # almohadilla', $vars['D']);
        $this->assertSame('literal \n', $vars['E']);
        $this->assertSame('', $vars['F']);
    }

    public function testParseIgnoresInvalidLines(): void
    {
        $this->assertSame([], Env::parse("sin igual\n=sinclave\n1BAD=x"));
    }

    public function testGetPrefersLoadedOverProcessEnv(): void
    {
        putenv('MEL_TEST_VAR=proceso');
        $this->assertSame('proceso', Env::get('MEL_TEST_VAR'));
        Env::set('MEL_TEST_VAR', 'env');
        $this->assertSame('env', Env::get('MEL_TEST_VAR'));
        putenv('MEL_TEST_VAR');
    }

    public function testDefaultsAndTypes(): void
    {
        $this->assertSame('x', Env::get('MEL_NOPE', 'x'));
        $this->assertNull(Env::get('MEL_NOPE'));
        Env::set('B1', 'true');
        Env::set('B2', 'off');
        Env::set('B3', '');
        Env::set('I1', '42');
        Env::set('I2', 'abc');
        $this->assertTrue(Env::bool('B1'));
        $this->assertFalse(Env::bool('B2', true));
        $this->assertTrue(Env::bool('B3', true), 'vacío = valor por defecto');
        $this->assertSame(42, Env::int('I1'));
        $this->assertSame(7, Env::int('I2', 7));
    }

    public function testLoadMissingFileIsNoop(): void
    {
        Env::load('/ruta/que/no/existe/.env');
        $this->assertNull(Env::get('MEL_NOPE'));
    }
}
