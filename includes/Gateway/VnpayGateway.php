<?php

declare(strict_types=1);

namespace Cosiana\Gateway;

use Cosiana\Core\Exceptions\BusinessException;
use Cosiana\Core\Logging\Logger;
use Cosiana\Repositories\InvoiceRepository;
use Cosiana\Repositories\VnpayTransactionRepository;
use Cosiana\Services\AuditLogService;
use Cosiana\Services\PaymentService;
use Cosiana\UseCases\PaymentVerifierManager;

/**
 * VNPay payment gateway — handles URL creation, IPN callbacks, and return URL.
 *
 * @see https://sandbox.vnpayment.vn/apis/docs/thanh-toan-pay/pay.html
 */
class VnpayGateway
{
    private const API_VERSION = '2.1.0';
    private const COMMAND_PAY = 'pay';
    private const LINK_EXPIRE_MINUTES = 15;

    public function __construct(
        private readonly VnpayConfig $config,
        private readonly VnpayTransactionRepository $txnRepo,
        private readonly PaymentService $paymentService,
        private readonly PaymentVerifierManager $paymentVerifier,
        private readonly InvoiceRepository $invoiceRepo,
        private readonly AuditLogService $audit,
        private readonly Logger $logger,
    ) {
    }

    /**
     * Create a VNPay payment URL for an invoice.
     *
     * @throws BusinessException If config is missing or invoice is invalid.
     * @return array{url: string, txn_id: int, txn_ref: string}
     */
    public function createPaymentUrl(int $invoiceId, string $ipAddress, string $locale = 'vn'): array
    {
        if (!$this->config->isConfigured()) {
            throw new BusinessException(
                'VNPay gateway is not configured. '
                . 'Define COSIANA_VNPAY_TMN_CODE and COSIANA_VNPAY_HASH_SECRET in wp-config.php.',
                'VNPAY_NOT_CONFIGURED',
            );
        }

        $invoice = $this->invoiceRepo->findOrFail($invoiceId);

        $status = (string) ($invoice['status'] ?? '');
        if (!in_array($status, ['pending', 'partial'], true)) {
            throw new BusinessException(
                sprintf('Invoice #%d cannot be paid: status is "%s".', $invoiceId, $status),
                'INVOICE_NOT_PAYABLE',
            );
        }

        // Calculate remaining amount
        $totalAmount    = (int) $invoice['total_amount'];
        $paidAmount     = (int) ($invoice['paid_amount'] ?? 0);
        $depositApplied = (int) ($invoice['deposit_applied_amount'] ?? 0);
        $remaining      = $totalAmount - $paidAmount - $depositApplied;

        if ($remaining <= 0) {
            throw new BusinessException(
                sprintf('Invoice #%d has no remaining balance.', $invoiceId),
                'INVOICE_FULLY_PAID',
            );
        }

        $txnRef    = $this->generateTxnRef($invoiceId);
        $now       = new \DateTimeImmutable('now', new \DateTimeZone('Asia/Ho_Chi_Minh'));
        $expireAt  = $now->modify('+' . self::LINK_EXPIRE_MINUTES . ' minutes');

        // Insert transaction record
        $txnId = $this->txnRepo->insert([
            'invoice_id'  => $invoiceId,
            'txn_ref'     => $txnRef,
            'amount'      => $remaining,
            'status'      => 'pending',
            'ip_address'  => $ipAddress,
            'expired_at'  => $expireAt->format('Y-m-d H:i:s'),
            'created_at'  => $now->format('Y-m-d H:i:s'),
        ]);

        // Build VNPay parameters
        $vnpParams = [
            'vnp_Version'    => self::API_VERSION,
            'vnp_Command'    => self::COMMAND_PAY,
            'vnp_TmnCode'    => $this->config->tmnCode,
            'vnp_Amount'     => $remaining * 100, // VNPay expects amount × 100
            'vnp_CreateDate' => $now->format('YmdHis'),
            'vnp_CurrCode'   => 'VND',
            'vnp_IpAddr'     => $ipAddress,
            'vnp_Locale'     => $locale,
            'vnp_OrderInfo'  => $this->buildOrderInfo($invoice),
            'vnp_OrderType'  => 'billpayment',
            'vnp_ReturnUrl'  => $this->getReturnUrl(),
            'vnp_TxnRef'     => $txnRef,
            'vnp_ExpireDate' => $expireAt->format('YmdHis'),
        ];

        // Build secure hash
        $vnpParams['vnp_SecureHash'] = $this->buildSecureHash($vnpParams);

        $paymentUrl = $this->config->paymentUrl . '?' . http_build_query($vnpParams);

        // Store the generated URL for reference
        $this->txnRepo->update($txnId, ['payment_url' => $paymentUrl]);

        $this->audit->log('vnpay_link_created', 'invoice', $invoiceId, null, [
            'txn_ref' => $txnRef,
            'amount'  => $remaining,
        ]);

        $this->logger->info('VNPay payment URL created', [
            'invoice_id' => $invoiceId,
            'txn_ref'    => $txnRef,
            'amount'     => $remaining,
        ]);

        return [
            'url'     => $paymentUrl,
            'txn_id'  => $txnId,
            'txn_ref' => $txnRef,
        ];
    }

    /**
     * Handle IPN (Instant Payment Notification) callback from VNPay.
     *
     * This is the primary handler that updates the database.
     * VNPay retries up to 10 times with 5-minute intervals.
     *
     * @param array<string, string> $params GET parameters from VNPay
     * @return array{RspCode: string, Message: string}
     */
    public function handleIpn(array $params): array
    {
        $this->logger->info('VNPay IPN received', $params);

        // Step 1: Verify secure hash
        if (!$this->verifySecureHash($params)) {
            $this->logger->warning('VNPay IPN invalid checksum', $params);
            return ['RspCode' => '97', 'Message' => 'Invalid Checksum'];
        }

        // Step 2: Look up transaction
        $txnRef = (string) ($params['vnp_TxnRef'] ?? '');
        $txn    = $this->txnRepo->findByTxnRef($txnRef);

        if ($txn === null) {
            $this->logger->warning('VNPay IPN: order not found', ['txn_ref' => $txnRef]);
            return ['RspCode' => '01', 'Message' => 'Order not found'];
        }

        // Step 3: Verify amount
        $vnpAmount = (int) ($params['vnp_Amount'] ?? 0);
        if ($vnpAmount !== (int) $txn['amount'] * 100) {
            $this->logger->warning('VNPay IPN: amount mismatch', [
                'expected' => (int) $txn['amount'] * 100,
                'received' => $vnpAmount,
            ]);
            return ['RspCode' => '04', 'Message' => 'Invalid Amount'];
        }

        // Step 4: Check if already processed (idempotency)
        if ((string) $txn['status'] !== 'pending') {
            $this->logger->info('VNPay IPN: already processed', [
                'txn_ref' => $txnRef,
                'status'  => $txn['status'],
            ]);
            return ['RspCode' => '02', 'Message' => 'Order already confirmed'];
        }

        $responseCode    = (string) ($params['vnp_ResponseCode'] ?? '99');
        $transactionNo   = (string) ($params['vnp_TransactionNo'] ?? '');
        $bankCode        = (string) ($params['vnp_BankCode'] ?? '');

        // Step 5: Process based on response code
        if ($responseCode === '00') {
            return $this->processSuccessfulPayment($txn, $transactionNo, $bankCode);
        }

        // Step 6: Payment failed
        $this->txnRepo->markFailed((int) $txn['id'], $responseCode);

        $this->audit->log('vnpay_payment_failed', 'invoice', (int) $txn['invoice_id'], null, [
            'txn_ref'       => $txnRef,
            'response_code' => $responseCode,
        ]);

        $this->logger->info('VNPay payment failed', [
            'txn_ref'       => $txnRef,
            'response_code' => $responseCode,
        ]);

        return ['RspCode' => '00', 'Message' => 'Confirm Success'];
    }

    /**
     * Handle Return URL — browser redirect after payment.
     *
     * This does NOT update the database (IPN handles that).
     * Only verifies the hash and returns display data.
     *
     * @param array<string, string> $params GET parameters from VNPay
     * @return array{success: bool, data: array<string, mixed>}
     */
    public function handleReturn(array $params): array
    {
        // Verify hash
        if (!$this->verifySecureHash($params)) {
            return [
                'success' => false,
                'data'    => [
                    'error_code'    => '97',
                    'error_message' => 'Invalid checksum — data may have been tampered with.',
                ],
            ];
        }

        $txnRef       = (string) ($params['vnp_TxnRef'] ?? '');
        $responseCode = (string) ($params['vnp_ResponseCode'] ?? '99');
        $vnpAmount    = (int) ($params['vnp_Amount'] ?? 0);

        $txn = $this->txnRepo->findByTxnRef($txnRef);

        $invoiceNo = '';
        if ($txn !== null) {
            $invoice   = $this->invoiceRepo->find((int) $txn['invoice_id']);
            $invoiceNo = (string) ($invoice['invoice_no'] ?? '');
        }

        if ($responseCode === '00') {
            return [
                'success' => true,
                'data'    => [
                    'txn_ref'        => $txnRef,
                    'invoice_no'     => $invoiceNo,
                    'amount'         => $vnpAmount / 100,
                    'transaction_no' => (string) ($params['vnp_TransactionNo'] ?? ''),
                    'bank_code'      => (string) ($params['vnp_BankCode'] ?? ''),
                ],
            ];
        }

        return [
            'success' => false,
            'data'    => [
                'txn_ref'        => $txnRef,
                'invoice_no'     => $invoiceNo,
                'amount'         => $vnpAmount / 100,
                'error_code'     => $responseCode,
                'error_message'  => $this->getResponseMessage($responseCode),
            ],
        ];
    }

    /**
     * Process a successful VNPay payment.
     *
     * Creates a payment record and auto-verifies it through the existing pipeline.
     *
     * @param array<string, mixed> $txn The vnpay_transaction record
     * @return array{RspCode: string, Message: string}
     */
    private function processSuccessfulPayment(array $txn, string $transactionNo, string $bankCode): array
    {
        $txnId     = (int) $txn['id'];
        $invoiceId = (int) $txn['invoice_id'];
        $amount    = (int) $txn['amount'];
        $txnRef    = (string) $txn['txn_ref'];

        try {
            // Create payment record (method=vnpay, idempotency key prevents duplicates)
            $paymentId = $this->paymentService->create([
                'invoice_id'      => $invoiceId,
                'amount'          => $amount,
                'method'          => 'vnpay',
                'transaction_ref' => $transactionNo,
                'idempotency_key' => 'vnpay_' . $txnRef,
                'paid_at'         => wp_date('Y-m-d H:i:s'),
            ]);

            // Auto-verify through the existing pipeline
            // This handles: status update, invoice paid_amount, ledger, deposit activation, etc.
            $this->paymentVerifier->verify($paymentId);

            // Mark VNPay transaction as success
            $this->txnRepo->markSuccess($txnId, $transactionNo, $bankCode, $paymentId);

            $this->audit->log('vnpay_payment_success', 'invoice', $invoiceId, null, [
                'txn_ref'        => $txnRef,
                'payment_id'     => $paymentId,
                'amount'         => $amount,
                'transaction_no' => $transactionNo,
                'bank_code'      => $bankCode,
            ]);

            $this->logger->info('VNPay payment processed successfully', [
                'txn_ref'    => $txnRef,
                'payment_id' => $paymentId,
                'invoice_id' => $invoiceId,
            ]);

            return ['RspCode' => '00', 'Message' => 'Confirm Success'];
        } catch (\Throwable $e) {
            $this->logger->error('VNPay IPN processing error', [
                'txn_ref' => $txnRef,
                'error'   => $e->getMessage(),
            ]);

            // Return 99 so VNPay retries
            return ['RspCode' => '99', 'Message' => 'Internal error'];
        }
    }

    /**
     * Build HMAC-SHA512 secure hash from parameters.
     *
     * @param array<string, mixed> $params
     */
    private function buildSecureHash(array $params): string
    {
        // Sort alphabetically by key
        ksort($params);

        $hashData = [];
        foreach ($params as $key => $value) {
            if ($key === 'vnp_SecureHash' || $key === 'vnp_SecureHashType') {
                continue;
            }
            if ($value !== '' && $value !== null) {
                $hashData[] = urlencode($key) . '=' . urlencode((string) $value);
            }
        }

        $hashString = implode('&', $hashData);

        return hash_hmac('sha512', $hashString, $this->config->hashSecret);
    }

    /**
     * Verify the secure hash from VNPay response parameters.
     *
     * @param array<string, string> $params
     */
    private function verifySecureHash(array $params): bool
    {
        $receivedHash = (string) ($params['vnp_SecureHash'] ?? '');

        if ($receivedHash === '') {
            return false;
        }

        $expected = $this->buildSecureHash($params);

        return hash_equals($expected, $receivedHash);
    }

    /**
     * Generate a unique transaction reference.
     *
     * Format: CSN{invoiceId}T{timestamp}{random}
     */
    private function generateTxnRef(int $invoiceId): string
    {
        return sprintf(
            'CSN%dT%s%s',
            $invoiceId,
            date('YmdHis'),
            strtoupper(substr(bin2hex(random_bytes(3)), 0, 6)),
        );
    }

    /**
     * Build the order info string (no diacritics per VNPay requirement).
     *
     * @param array<string, mixed> $invoice
     */
    private function buildOrderInfo(array $invoice): string
    {
        $invoiceNo = (string) ($invoice['invoice_no'] ?? $invoice['id']);

        return 'Thanh toan hoa don ' . $invoiceNo;
    }

    /**
     * Get the IPN callback URL.
     */
    public function getIpnUrl(): string
    {
        return admin_url('admin-ajax.php?action=cosiana_vnpay_ipn');
    }

    /**
     * Get the return URL for browser redirect.
     */
    public function getReturnUrl(): string
    {
        return admin_url('admin-ajax.php?action=cosiana_vnpay_return');
    }

    /**
     * Human-readable VNPay response code message.
     */
    private function getResponseMessage(string $code): string
    {
        $messages = [
            '00' => 'Giao dich thanh cong',
            '07' => 'Trừ tiền thành công. Giao dịch bị nghi ngờ (liên quan tới lừa đảo, giao dịch bất thường).',
            '09' => 'Thẻ/Tài khoản chưa đăng ký dịch vụ InternetBanking tại ngân hàng.',
            '10' => 'Xác thực thông tin thẻ/tài khoản không đúng quá 3 lần.',
            '11' => 'Đã hết hạn chờ thanh toán. Xin quý khách vui lòng thực hiện lại giao dịch.',
            '12' => 'Thẻ/Tài khoản bị khóa.',
            '13' => 'Quý khách nhập sai mật khẩu xác thực giao dịch (OTP).',
            '24' => 'Quý khách hủy giao dịch.',
            '51' => 'Tài khoản không đủ số dư để thực hiện giao dịch.',
            '65' => 'Tài khoản đã vượt quá hạn mức giao dịch trong ngày.',
            '75' => 'Ngân hàng thanh toán đang bảo trì.',
            '79' => 'Nhập sai mật khẩu thanh toán quá số lần quy định.',
            '99' => 'Lỗi không xác định.',
        ];

        return $messages[$code] ?? 'Lỗi không xác định (mã: ' . $code . ').';
    }

    /**
     * Check if the gateway is configured and available.
     */
    public function isAvailable(): bool
    {
        return $this->config->isConfigured();
    }
}
