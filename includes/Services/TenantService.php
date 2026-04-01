<?php

declare(strict_types=1);

namespace Cosiana\Services;

use Cosiana\Core\Validation\Rules\EmailRule;
use Cosiana\Core\Validation\Rules\RequiredRule;
use Cosiana\Core\Validation\Validator;
use Cosiana\Repositories\TenantRepository;

class TenantService
{
    public function __construct(
        private readonly TenantRepository $repository,
        private readonly AuditLogService $audit
    ) {
    }

    /**
     * Find a tenant by ID.
     *
     * @return array<string, mixed>|null
     */
    public function find(int $id): ?array
    {
        $row = $this->repository->find($id);

        return $row !== null ? $this->decryptRow($row) : null;
    }

    /**
     * Find a tenant by ID or throw EntityNotFoundException.
     *
     * @return array<string, mixed>
     */
    public function findOrFail(int $id): array
    {
        $row = $this->repository->findOrFail($id);

        return $this->decryptRow($row);
    }

    /**
     * Create a new tenant.
     *
     * @param array<string, mixed> $data
     * @return int The new tenant ID.
     */
    public function create(array $data): int
    {
        $validated = $this->validate($data);

        if (isset($validated['id_number'])) {
            $validated['id_number'] = $this->encryptIdNumber($validated['id_number']);
        }

        $validated['created_at'] = wp_date('Y-m-d H:i:s');
        $validated['payment_token'] = self::generateToken();

        $id = $this->repository->insert($validated);

        $this->audit->log('created', 'tenant', $id, null, [
            'name'  => $validated['name'] ?? '',
            'phone' => $validated['phone'] ?? '',
            'email' => $validated['email'] ?? '',
        ]);

        return $id;
    }

    /**
     * Update an existing tenant.
     *
     * @param array<string, mixed> $data
     */
    public function update(int $id, array $data): void
    {
        $before = $this->repository->findOrFail($id);

        $validated = $this->validate($data);

        if (isset($validated['id_number'])) {
            $validated['id_number'] = $this->encryptIdNumber($validated['id_number']);
        }

        $validated['updated_at'] = wp_date('Y-m-d H:i:s');

        $this->repository->update($id, $validated);

        $sanitizedBefore = [
            'name'  => $before['name'] ?? '',
            'phone' => $before['phone'] ?? '',
            'email' => $before['email'] ?? '',
        ];
        $sanitizedAfter = [
            'name'  => $validated['name'] ?? '',
            'phone' => $validated['phone'] ?? '',
            'email' => $validated['email'] ?? '',
        ];
        $this->audit->log('updated', 'tenant', $id, $sanitizedBefore, $sanitizedAfter);
    }

    /**
     * Delete a tenant.
     */
    public function delete(int $id): void
    {
        $before = $this->repository->findOrFail($id);

        $this->repository->delete($id);

        $this->audit->log('deleted', 'tenant', $id, [
            'name'  => $before['name'] ?? '',
            'phone' => $before['phone'] ?? '',
            'email' => $before['email'] ?? '',
        ]);
    }

    /**
     * Regenerate the payment token for a tenant.
     *
     * @return string The new token.
     */
    public function regenerateToken(int $id): string
    {
        $this->repository->findOrFail($id);

        $token = self::generateToken();
        $this->repository->update($id, ['payment_token' => $token]);

        return $token;
    }

    /**
     * Generate a unique payment token.
     */
    public static function generateToken(): string
    {
        return bin2hex(random_bytes(32));
    }

    /**
     * Validate tenant data.
     *
     * @param array<string, mixed> $data
     * @return array<string, mixed>
     */
    private function validate(array $data): array
    {
        $validator = new Validator([
            'name'      => [new RequiredRule()],
            'email'     => [new EmailRule()],
            'phone'     => [],
            'id_number' => [],
        ]);

        return $validator->validate($data);
    }

    /**
     * Encrypt an ID number for storage.
     */
    private function encryptIdNumber(?string $plain): ?string
    {
        if ($plain === null || $plain === '') {
            return null;
        }

        $key = substr(hash('sha256', wp_salt('auth')), 0, 32);
        $iv = openssl_random_pseudo_bytes(16);
        $encrypted = openssl_encrypt($plain, 'AES-256-CBC', $key, 0, $iv);

        if ($encrypted === false) {
            return null;
        }

        return base64_encode($iv . '::' . $encrypted);
    }

    /**
     * Decrypt an ID number from storage.
     */
    private function decryptIdNumber(?string $encrypted): ?string
    {
        if ($encrypted === null || $encrypted === '') {
            return null;
        }

        $key = substr(hash('sha256', wp_salt('auth')), 0, 32);
        $decoded = base64_decode($encrypted, true);

        if ($decoded === false) {
            return null;
        }

        $parts = explode('::', $decoded, 2);

        if (count($parts) !== 2) {
            return null;
        }

        [$iv, $ciphertext] = $parts;

        $decrypted = openssl_decrypt($ciphertext, 'AES-256-CBC', $key, 0, $iv);

        return $decrypted !== false ? $decrypted : null;
    }

    /**
     * Decrypt the id_number field in a single row.
     *
     * @param array<string, mixed> $row
     * @return array<string, mixed>
     */
    private function decryptRow(array $row): array
    {
        if (isset($row['id_number'])) {
            $row['id_number'] = $this->decryptIdNumber($row['id_number']);
        }

        return $row;
    }

    /**
     * Decrypt the id_number field in multiple rows.
     *
     * @param array<int, array<string, mixed>> $rows
     * @return array<int, array<string, mixed>>
     */
    private function decryptRows(array $rows): array
    {
        return array_map(fn(array $row): array => $this->decryptRow($row), $rows);
    }
}
