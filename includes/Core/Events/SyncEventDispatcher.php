<?php

declare(strict_types=1);

namespace Cosiana\Core\Events;

use Cosiana\Core\Database\TransactionManager;

class SyncEventDispatcher implements EventDispatcherInterface
{
    private string $prefix;

    public function __construct(
        private readonly TransactionManager $tx,
        string $prefix = 'cosiana_rental_',
    ) {
        $this->prefix = $prefix;
    }

    public function dispatch(object $event): void
    {
        $hook = $this->resolveHook($event);
        do_action($hook, $event);
    }

    public function listen(string $eventClass, callable $listener, int $priority = 10): void
    {
        $hook = $this->prefix . $this->classToHook($eventClass);
        add_action($hook, $listener, $priority, 1);
    }

    public function dispatchAfterCommit(object $event): void
    {
        if ($this->tx->getDepth() > 0) {
            $this->tx->afterCommit(fn () => $this->dispatch($event));
        } else {
            $this->dispatch($event);
        }
    }

    private function resolveHook(object $event): string
    {
        return $this->prefix . $this->classToHook($event::class);
    }

    private function classToHook(string $className): string
    {
        $short = (new \ReflectionClass($className))->getShortName();

        // CamelCase → snake_case
        return strtolower((string) preg_replace('/(?<!^)[A-Z]/', '_$0', $short));
    }
}
