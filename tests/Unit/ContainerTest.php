<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Core\Container;
use Tests\TestCase;

interface ContainerTestContract {}
final class CtLeaf {}
final class CtMid { public function __construct(public readonly CtLeaf $leaf, public readonly int $n = 3) {} }
final class CtNeedsScalar { public function __construct(public readonly string $dsn) {} }
final class CtA { public function __construct(public readonly CtB $b) {} }
final class CtB { public function __construct(public readonly CtA $a) {} }

final class ContainerTest extends TestCase
{
    public function testAutowiresRecursivelyAndSharesInstances(): void
    {
        $c = new Container();
        $mid = $c->get(CtMid::class);
        $this->assertInstanceOf(CtLeaf::class, $mid->leaf);
        $this->assertSame(3, $mid->n);
        $this->assertSame($mid, $c->get(CtMid::class));
        $this->assertSame($mid->leaf, $c->get(CtLeaf::class));
    }

    public function testFactoryAndInstanceBindings(): void
    {
        $c = new Container();
        $c->singleton(CtNeedsScalar::class, fn() => new CtNeedsScalar('mysql:x'));
        $this->assertSame('mysql:x', $c->get(CtNeedsScalar::class)->dsn);

        $leaf = new CtLeaf();
        $c->instance(CtLeaf::class, $leaf);
        $this->assertSame($leaf, $c->get(CtLeaf::class));
    }

    public function testScalarWithoutFactoryFails(): void
    {
        $this->expectException(\LogicException::class);
        (new Container())->get(CtNeedsScalar::class);
    }

    public function testInterfaceWithoutBindingFails(): void
    {
        $this->expectException(\LogicException::class);
        (new Container())->get(ContainerTestContract::class);
    }

    public function testCircularDependencyIsDetected(): void
    {
        $this->expectException(\LogicException::class);
        $this->expectExceptionMessage('circular');
        (new Container())->get(CtA::class);
    }
}
