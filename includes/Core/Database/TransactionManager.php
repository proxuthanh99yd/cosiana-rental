<?php

declare(strict_types=1);

namespace Cosiana\Core\Database;

use Cosiana\Core\Logging\Logger;

class TransactionManager
{
    private \wpdb $wpdb;
    private Logger $logger;
    private int $transactionDepth = 0;

    /** @var array<callable> */
    private array $afterCommitCallbacks = [];

    public function __construct(\wpdb $wpdb, Logger $logger)
    {
        $this->wpdb = $wpdb;
        $this->logger = $logger;
    }

    public function begin(): void
    {
        if ($this->transactionDepth === 0) {
            $this->wpdb->query('START TRANSACTION');
            $this->logger->debug('Transaction started.');
        }
        $this->transactionDepth++;
    }

    public function commit(): void
    {
        if ($this->transactionDepth <= 0) {
            throw new \LogicException('Cannot commit: no transaction in progress.');
        }

        $this->transactionDepth--;

        if ($this->transactionDepth === 0) {
            $this->wpdb->query('COMMIT');
            $this->logger->debug('Transaction committed.');
            $this->fireAfterCommitCallbacks();
        }
    }

    public function rollback(): void
    {
        if ($this->transactionDepth <= 0) {
            throw new \LogicException('Cannot rollback: no transaction in progress.');
        }

        $this->transactionDepth = 0;
        $this->afterCommitCallbacks = [];
        $this->wpdb->query('ROLLBACK');
        $this->logger->debug('Transaction rolled back.');
    }

    /**
     * @template T
     * @param callable(): T $callback
     * @return T
     */
    public function transaction(callable $callback): mixed
    {
        $this->begin();

        try {
            $result = $callback();
            $this->commit();
            return $result;
        } catch (\Throwable $e) {
            $this->rollback();
            $this->logger->error('Transaction failed: ' . $e->getMessage());
            throw $e;
        }
    }

    public function getDepth(): int
    {
        return $this->transactionDepth;
    }

    /**
     * Register a callback to be executed after the outermost transaction commits.
     */
    public function afterCommit(callable $callback): void
    {
        $this->afterCommitCallbacks[] = $callback;
    }

    private function fireAfterCommitCallbacks(): void
    {
        $callbacks = $this->afterCommitCallbacks;
        $this->afterCommitCallbacks = [];

        foreach ($callbacks as $cb) {
            try {
                $cb();
            } catch (\Throwable $e) {
                $this->logger->error('afterCommit callback failed: ' . $e->getMessage());
            }
        }
    }
}
