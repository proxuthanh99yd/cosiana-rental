<?php

declare(strict_types=1);

namespace Cosiana\Core\Helpers;

class TenantCrypto
{
    /**
     * Encrypt an ID number for storage.
     */
    public static function encryptIdNumber(?string $plain): ?string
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
    public static function decryptIdNumber(?string $encrypted): ?string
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
    public static function decryptRow(array $row): array
    {
        if (isset($row['id_number'])) {
            $row['id_number'] = self::decryptIdNumber($row['id_number']);
        }

        return $row;
    }

    /**
     * Decrypt the id_number field in multiple rows.
     *
     * @param array<int, array<string, mixed>> $rows
     * @return array<int, array<string, mixed>>
     */
    public static function decryptRows(array $rows): array
    {
        return array_map(fn(array $row): array => self::decryptRow($row), $rows);
    }
}
