<?php

declare(strict_types=1);

namespace Cosiana\Core\Events;

class EventDispatcher
{
    private string $prefix;

    public function __construct(string $prefix = 'cosiana_rental_')
    {
        $this->prefix = $prefix;
    }

    public function dispatch(string $eventName, mixed ...$args): void
    {
        do_action($this->prefix . $eventName, ...$args);
    }

    public function listen(string $eventName, callable $listener, int $priority = 10): void
    {
        add_action($this->prefix . $eventName, $listener, $priority, 10);
    }

    public function filter(string $filterName, mixed $value, mixed ...$args): mixed
    {
        return apply_filters($this->prefix . $filterName, $value, ...$args);
    }
}
