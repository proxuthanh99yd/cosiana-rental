<?php

declare(strict_types=1);

namespace Cosiana\Core\Helpers;

use Cosiana\Domain\ValueObjects\ContractNo;

final class StringHelper
{
    public static function generateContractNo(int $year, int $sequence): ContractNo
    {
        return ContractNo::generate($year, $sequence);
    }

    public static function generateInvoiceNo(int $year, int $month, int $sequence): string
    {
        return sprintf('INV-%04d%02d-%04d', $year, $month, $sequence);
    }

    public static function generateTransactionRef(): string
    {
        return sprintf(
            'TXN-%s-%s',
            gmdate('YmdHis'),
            strtoupper(substr(bin2hex(random_bytes(4)), 0, 8))
        );
    }

    public static function sanitize(string $input): string
    {
        return sanitize_text_field($input);
    }

    public static function truncate(string $text, int $length = 100, string $suffix = '...'): string
    {
        if (mb_strlen($text) <= $length) {
            return $text;
        }
        return mb_substr($text, 0, $length) . $suffix;
    }
}
