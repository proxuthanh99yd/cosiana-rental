<?php

declare(strict_types=1);

namespace Cosiana\Core\Logging;

class Logger
{
    private string $channel;
    private bool $enabled;

    public function __construct(string $channel = 'cosiana-rental', bool $enabled = true)
    {
        $this->channel = $channel;
        $this->enabled = $enabled;
    }

    public function info(string $message, array $context = []): void
    {
        $this->log('INFO', $message, $context);
    }

    public function warning(string $message, array $context = []): void
    {
        $this->log('WARNING', $message, $context);
    }

    public function error(string $message, array $context = []): void
    {
        $this->log('ERROR', $message, $context);
    }

    public function debug(string $message, array $context = []): void
    {
        if (!defined('WP_DEBUG') || !WP_DEBUG) {
            return;
        }
        $this->log('DEBUG', $message, $context);
    }

    private function log(string $level, string $message, array $context): void
    {
        if (!$this->enabled) {
            return;
        }

        $formatted = sprintf(
            '[%s] %s.%s: %s %s',
            gmdate('Y-m-d H:i:s'),
            $this->channel,
            $level,
            $message,
            $context ? json_encode($context, JSON_UNESCAPED_UNICODE) : ''
        );

        error_log(trim($formatted));
    }
}
