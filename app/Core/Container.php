<?php

declare(strict_types=1);

namespace App\Core;

use Closure;
use ReflectionClass;
use ReflectionNamedType;

/**
 * Contenedor de dependencias mínimo con autowiring.
 *
 * - `singleton()` registra una fábrica explícita (para servicios que necesitan configuración).
 * - Cualquier otra clase concreta se construye automáticamente resolviendo por tipo los
 *   parámetros del constructor (controladores, servicios, repositorios, middleware).
 * - Todas las instancias son compartidas (un objeto por clase y petición).
 */
final class Container
{
    /** @var array<string,Closure(self):object> */
    private array $factories = [];

    /** @var array<string,object> */
    private array $instances = [];

    /** @var array<string,bool> clases en construcción (detección de ciclos) */
    private array $resolving = [];

    /** @param Closure(self):object $factory */
    public function singleton(string $id, Closure $factory): void
    {
        $this->factories[$id] = $factory;
        unset($this->instances[$id]);
    }

    public function instance(string $id, object $object): void
    {
        $this->instances[$id] = $object;
    }

    public function has(string $id): bool
    {
        return isset($this->instances[$id]) || isset($this->factories[$id]) || class_exists($id);
    }

    /**
     * @template T of object
     * @param class-string<T>|string $id
     * @return ($id is class-string<T> ? T : object)
     */
    public function get(string $id): object
    {
        if (isset($this->instances[$id])) {
            return $this->instances[$id];
        }
        if (isset($this->resolving[$id])) {
            throw new \LogicException("Dependencia circular al resolver {$id}.");
        }
        $this->resolving[$id] = true;
        try {
            $object = isset($this->factories[$id]) ? ($this->factories[$id])($this) : $this->build($id);
        } finally {
            unset($this->resolving[$id]);
        }
        return $this->instances[$id] = $object;
    }

    private function build(string $class): object
    {
        if (!class_exists($class)) {
            throw new \LogicException("No se puede resolver '{$class}': no existe la clase ni hay fábrica registrada.");
        }
        $ref = new ReflectionClass($class);
        if (!$ref->isInstantiable()) {
            throw new \LogicException("{$class} no es instanciable; regístralo con singleton().");
        }
        $ctor = $ref->getConstructor();
        if ($ctor === null) {
            return new $class();
        }
        $args = [];
        foreach ($ctor->getParameters() as $p) {
            $type = $p->getType();
            if ($type instanceof ReflectionNamedType && !$type->isBuiltin()) {
                $typeName = $type->getName();
                $canResolve = isset($this->instances[$typeName])
                    || isset($this->factories[$typeName])
                    || (class_exists($typeName) && (new ReflectionClass($typeName))->isInstantiable());
                if ($canResolve) {
                    $args[] = $this->get($typeName);
                    continue;
                }
            }
            if ($p->isDefaultValueAvailable()) {
                $args[] = $p->getDefaultValue();
            } elseif ($type instanceof ReflectionNamedType && !$type->isBuiltin()) {
                $args[] = $this->get($type->getName());
            } else {
                throw new \LogicException("No se puede autoconstruir {$class}: el parámetro \${$p->getName()} necesita una fábrica.");
            }
        }
        return $ref->newInstanceArgs($args);
    }
}
