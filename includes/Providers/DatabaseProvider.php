<?php

declare(strict_types=1);

namespace Cosiana\Providers;

use Cosiana\Core\Database\TransactionManager;
use Cosiana\Core\Logging\Logger;
use Cosiana\Core\ServiceProvider;
use Cosiana\Database\Schema;

class DatabaseProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->container->instance('wpdb', $GLOBALS['wpdb']);

        $this->container->singleton(TransactionManager::class, function ($c) {
            return new TransactionManager(
                $c->make('wpdb'),
                $c->make(Logger::class)
            );
        });

        $this->container->singleton(Schema::class, function ($c) {
            $dbConfig = require dirname(__DIR__, 2) . '/config/database.php';
            return new Schema($c->make('wpdb'), $dbConfig['prefix']);
        });
    }
}
