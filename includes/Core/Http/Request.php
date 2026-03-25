<?php

declare(strict_types=1);

namespace Cosiana\Core\Http;

class Request
{
    /** @var array<string, mixed> */
    private array $getData;

    /** @var array<string, mixed> */
    private array $postData;

    /** @var array<string, mixed> */
    private array $serverData;

    public function __construct(
        ?array $get = null,
        ?array $post = null,
        ?array $server = null
    ) {
        $this->getData = $get ?? $_GET;
        $this->postData = $post ?? $_POST;
        $this->serverData = $server ?? $_SERVER;
    }

    public function input(string $key, mixed $default = null): mixed
    {
        return $this->postData[$key] ?? $this->getData[$key] ?? $default;
    }

    public function get(string $key, mixed $default = null): mixed
    {
        return $this->getData[$key] ?? $default;
    }

    public function post(string $key, mixed $default = null): mixed
    {
        return $this->postData[$key] ?? $default;
    }

    /**
     * @return array<string, mixed>
     */
    public function all(): array
    {
        return array_merge($this->getData, $this->postData);
    }

    /**
     * @param string[] $keys
     * @return array<string, mixed>
     */
    public function only(array $keys): array
    {
        return array_intersect_key($this->all(), array_flip($keys));
    }

    public function method(): string
    {
        return strtoupper((string) ($this->serverData['REQUEST_METHOD'] ?? 'GET'));
    }

    public function isPost(): bool
    {
        return $this->method() === 'POST';
    }

    public function verifyNonce(string $action, string $nonceField = '_wpnonce'): bool
    {
        $nonce = $this->input($nonceField);
        if ($nonce === null) {
            return false;
        }
        return (bool) wp_verify_nonce((string) $nonce, $action);
    }

    public function requireNonce(string $action, string $nonceField = '_wpnonce'): void
    {
        if (!$this->verifyNonce($action, $nonceField)) {
            wp_die(
                esc_html__('Security check failed.', 'cosiana-rental'),
                esc_html__('Forbidden', 'cosiana-rental'),
                ['response' => 403]
            );
        }
    }
}
