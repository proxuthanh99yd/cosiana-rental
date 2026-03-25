<?php

declare(strict_types=1);

namespace Cosiana\Core;

abstract class ServiceProvider
{
    public function __construct(
        protected readonly Container $container
    ) {
    }

    /**
     * Register bindings into the container.
     */
    abstract public function register(): void;

    /**
     * Boot the service provider (called after all providers are registered).
     */
    public function boot(): void
    {
    }
}
