<?php

declare(strict_types=1);

namespace Cosiana\Admin\Controllers;

use Cosiana\Core\Exceptions\BusinessException;
use Cosiana\Gateway\VnpayGateway;

/**
 * Admin AJAX controller for VNPay operations.
 */
class VnpayController
{
    public function __construct(
        private readonly VnpayGateway $gateway,
    ) {
    }

    /**
     * AJAX: Create a VNPay payment URL for an invoice.
     *
     * Action: wp_ajax_cosiana_vnpay_create_link
     */
    public function ajaxCreatePaymentLink(): never
    {
        check_ajax_referer('cosiana_vnpay', '_nonce');

        $invoiceId = (int) ($_POST['invoice_id'] ?? 0);

        if ($invoiceId <= 0) {
            wp_send_json_error(['message' => __('Invalid invoice ID.', 'cosiana-rental')], 400);
        }

        try {
            $ipAddress = $this->getClientIp();
            $result    = $this->gateway->createPaymentUrl($invoiceId, $ipAddress);

            wp_send_json_success([
                'url'     => $result['url'],
                'txn_ref' => $result['txn_ref'],
            ]);
        } catch (BusinessException $e) {
            wp_send_json_error(['message' => $e->getMessage()], 422);
        } catch (\Throwable $e) {
            wp_send_json_error(['message' => __('Failed to create payment link.', 'cosiana-rental')], 500);
        }
    }

    /**
     * Get the client IP address.
     */
    private function getClientIp(): string
    {
        $headers = [
            'HTTP_X_FORWARDED_FOR',
            'HTTP_X_REAL_IP',
            'HTTP_CLIENT_IP',
            'REMOTE_ADDR',
        ];

        foreach ($headers as $header) {
            $value = $_SERVER[$header] ?? '';
            if ($value !== '') {
                // X-Forwarded-For may contain multiple IPs; use the first
                $ips = explode(',', (string) $value);
                $ip  = trim($ips[0]);
                if (filter_var($ip, FILTER_VALIDATE_IP)) {
                    return $ip;
                }
            }
        }

        return '127.0.0.1';
    }
}
