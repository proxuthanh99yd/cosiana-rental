<?php

declare(strict_types=1);

namespace Cosiana\Core\Events;

interface EventDispatcherInterface
{
    /**
     * Dispatch an event immediately.
     */
    public function dispatch(object $event): void;

    /**
     * Register a listener for a given event class.
     */
    public function listen(string $eventClass, callable $listener, int $priority = 10): void;

    /**
     * Queue an event to be dispatched after the current transaction commits.
     * If no transaction is active, dispatch immediately.
     */
    public function dispatchAfterCommit(object $event): void;
}
