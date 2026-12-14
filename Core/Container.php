<?php

declare(strict_types=1);

namespace App\Core;

use Closure;
use ReflectionClass;
use ReflectionNamedType;
use RuntimeException;

/**
 * Container minimal de injecție a dependențelor, cu autowiring prin Reflection.
 * Toate serviciile sunt creați o singură dată pe cerere.
 */
final class Container
{
    /** @var array<string,Closure(Container): object> */
    private array $fabrici = [];

    /** @var array<string,object> */
    private array $instante = [];

    /** @param Closure(Container): object $fabrica */
    public function leaga(string $id, Closure $fabrica): void
    {
        $this->fabrici[$id] = $fabrica;
        unset($this->instante[$id]);
    }

    public function seteaza(string $id, object $instanta): void
    {
        $this->instante[$id] = $instanta;
    }

    /**
     * @template T of object
     * @param class-string<T> $id
     * @return T
     */
    public function get(string $id): object
    {
        if (isset($this->instante[$id])) {
            /** @var T */
            return $this->instante[$id];
        }
        $obiect = isset($this->fabrici[$id]) ? ($this->fabrici[$id])($this) : $this->construieste($id);
        $this->instante[$id] = $obiect;

        /** @var T */
        return $obiect;
    }

    private function construieste(string $clasa): object
    {
        if (!class_exists($clasa)) {
            throw new RuntimeException("Serviciul {$clasa} nu este definit în container.");
        }
        $reflectie = new ReflectionClass($clasa);
        if (!$reflectie->isInstantiable()) {
            throw new RuntimeException("Clasa {$clasa} nu poate fi instanțiată; adăugați o legătură în container.");
        }
        $constructor = $reflectie->getConstructor();
        if ($constructor === null) {
            return new $clasa();
        }

        $argumente = [];
        foreach ($constructor->getParameters() as $parametru) {
            $tip = $parametru->getType();
            if ($tip instanceof ReflectionNamedType && !$tip->isBuiltin()) {
                $argumente[] = $this->get($tip->getName());
            } elseif ($parametru->isDefaultValueAvailable()) {
                $argumente[] = $parametru->getDefaultValue();
            } else {
                throw new RuntimeException("Nu pot rezolva parametrul \${$parametru->getName()} al clasei {$clasa}.");
            }
        }

        return $reflectie->newInstanceArgs($argumente);
    }
}
