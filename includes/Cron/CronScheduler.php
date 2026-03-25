<?php

declare(strict_types=1);

namespace Cosiana\Cron;

class CronScheduler
{
    /** @var array<string, array{callback: callable, interval: string}> */
    private array $jobs = [];

    /**
     * Register a recurring cron job.
     */
    public function register(string $hook, callable $callback, string $interval = 'hourly'): void
    {
        $this->jobs[$hook] = [
            'callback' => $callback,
            'interval' => $interval,
        ];
    }

    /**
     * Schedule all registered jobs (call on plugin activation).
     */
    public function scheduleAll(): void
    {
        foreach ($this->jobs as $hook => $job) {
            if (!wp_next_scheduled($hook)) {
                wp_schedule_event(time(), $job['interval'], $hook);
            }
        }
    }

    /**
     * Attach WordPress action hooks for all registered jobs (call on boot).
     */
    public function hookAll(): void
    {
        foreach ($this->jobs as $hook => $job) {
            add_action($hook, $job['callback']);
        }
    }

    /**
     * Unschedule all registered jobs (call on plugin deactivation).
     */
    public function unscheduleAll(): void
    {
        foreach ($this->jobs as $hook => $_) {
            $timestamp = wp_next_scheduled($hook);
            if ($timestamp) {
                wp_unschedule_event($timestamp, $hook);
            }
        }
    }

    /**
     * @return string[]
     */
    public function getHooks(): array
    {
        return array_keys($this->jobs);
    }
}
