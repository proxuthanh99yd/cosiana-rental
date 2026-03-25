<?php

declare(strict_types=1);

namespace Cosiana\Core;

use Closure;
use InvalidArgumentException;

class Container
{
    /** @var array<string, Closure> */
    private array $bindings = [];

    /** @var array<string, object> */
    private array $singletons = [];

    /** @var array<string, true> */
    private array $singletonKeys = [];

    /**
     * Register a factory binding.
     */
    public function bind(string $abstract, Closure $factory): void
    {
        $this->bindings[$abstract] = $factory;
    }

    /**
     * Register a factory binding as a singleton.
     */
    public function singleton(string $abstract, Closure $factory): void
    {
        $this->bindings[$abstract] = $factory;
        $this->singletonKeys[$abstract] = true;
    }

    /**
     * Resolve a binding from the container.
     *
     * @template T
     *
     * @param class-string<T> $abstract
     *
     * @return T
     *
     * @throws InvalidArgumentException If the abstract is not bound.
     */
    public function make(string $abstract): mixed
    {
        if (isset($this->singletons[$abstract])) {
            return $this->singletons[$abstract];
        }

        if (!isset($this->bindings[$abstract])) {
            throw new InvalidArgumentException(
                sprintf('No binding registered for [%s].', $abstract)
            );
        }

        $object = ($this->bindings[$abstract])($this);

        if (isset($this->singletonKeys[$abstract])) {
            $this->singletons[$abstract] = $object;
        }

        return $object;
    }

    /**
     * Determine if a binding exists in the container.
     */
    public function has(string $abstract): bool
    {
        return isset($this->bindings[$abstract]) || isset($this->singletons[$abstract]);
    }

    /**
     * Pre-register an existing object instance as a singleton.
     */
    public function instance(string $abstract, object $instance): void
    {
        $this->singletons[$abstract] = $instance;
    }
}
