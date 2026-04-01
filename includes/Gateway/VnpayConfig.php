<?php

declare(strict_types=1);

namespace Cosiana\Gateway;

/**
 * Value Object holding VNPay gateway configuration.
 *
 * Reads credentials from wp-config.php constants:
 *   COSIANA_VNPAY_TMN_CODE    — Merchant terminal code (8 chars)
 *   COSIANA_VNPAY_HASH_SECRET — HMAC-SHA512 secret key
 *   COSIANA_VNPAY_SANDBOX     — true for sandbox (default), false for production
 */
class VnpayConfig
{
    private const SANDBOX_PAYMENT_URL = 'https://sandbox.vnpayment.vn/paymentv2/vpcpay.html';
    private const PRODUCTION_PAYMENT_URL = 'https://pay.vnpay.vn/vpcpay.html';

    private const SANDBOX_API_URL = 'https://sandbox.vnpayment.vn/merchant_webapi/api/transaction';
    private const PRODUCTION_API_URL = 'https://merchant.vnpay.vn/merchant_webapi/api/transaction';

    public function __construct(
        public readonly string $tmnCode,
        public readonly string $hashSecret,
        public readonly string $paymentUrl,
        public readonly string $apiUrl,
        public readonly bool $sandbox,
    ) {
    }

    /**
     * Factory: read config from wp-config.php constants.
     */
    public static function fromConstants(): self
    {
        $sandbox = defined('COSIANA_VNPAY_SANDBOX')
            ? (bool) COSIANA_VNPAY_SANDBOX
            : true;

        return new self(
            tmnCode: defined('COSIANA_VNPAY_TMN_CODE') ? (string) COSIANA_VNPAY_TMN_CODE : '',
            hashSecret: defined('COSIANA_VNPAY_HASH_SECRET') ? (string) COSIANA_VNPAY_HASH_SECRET : '',
            paymentUrl: $sandbox ? self::SANDBOX_PAYMENT_URL : self::PRODUCTION_PAYMENT_URL,
            apiUrl: $sandbox ? self::SANDBOX_API_URL : self::PRODUCTION_API_URL,
            sandbox: $sandbox,
        );
    }

    /**
     * Check if the gateway has been configured with valid credentials.
     */
    public function isConfigured(): bool
    {
        return $this->tmnCode !== '' && $this->hashSecret !== '';
    }
}
