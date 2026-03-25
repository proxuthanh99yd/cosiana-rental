<?php

declare(strict_types=1);

namespace Cosiana\Core;

use Cosiana\Database\Schema;

class App
{
    private static ?self $instance = null;
    private Container $container;

    /** @var class-string<ServiceProvider>[] */
    private array $providers = [];

    /** @var ServiceProvider[] */
    private array $bootedProviders = [];

    private function __construct()
    {
        $this->container = new Container();
        $this->container->instance(self::class, $this);
        $this->container->instance(Container::class, $this->container);
    }

    public static function getInstance(): self
    {
        if (self::$instance === null) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    public function getContainer(): Container
    {
        return $this->container;
    }

    /**
     * @param class-string<ServiceProvider>[] $providers
     */
    public function registerProviders(array $providers): self
    {
        $this->providers = $providers;
        return $this;
    }

    public function boot(): void
    {
        foreach ($this->providers as $providerClass) {
            $provider = new $providerClass($this->container);
            $provider->register();
            $this->bootedProviders[] = $provider;
        }

        foreach ($this->bootedProviders as $provider) {
            $provider->boot();
        }
    }

    public function runMigrations(): void
    {
        /** @var Schema $schema */
        $schema = $this->container->make(Schema::class);
        $schema->run();
    }

    public function dropAllTables(): void
    {
        /** @var Schema $schema */
        $schema = $this->container->make(Schema::class);
        $schema->dropAll();
    }

    public static function reset(): void
    {
        self::$instance = null;
    }
}
