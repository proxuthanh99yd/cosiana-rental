<?php

declare(strict_types=1);

namespace Cosiana\Gateway;

use Cosiana\Core\Container;
use Cosiana\Core\Logging\Logger;

/**
 * Register public-facing VNPay endpoints via admin-ajax.php.
 *
 * Two endpoints:
 *   - IPN:    /wp-admin/admin-ajax.php?action=cosiana_vnpay_ipn
 *   - Return: /wp-admin/admin-ajax.php?action=cosiana_vnpay_return
 *
 * Both use wp_ajax_nopriv_ hooks so they work without WordPress login
 * (VNPay server and tenant browser).
 */
class VnpayEndpoints
{
    public function __construct(
        private readonly Container $container,
    ) {
    }

    /**
     * Register AJAX actions for IPN and Return URL.
     */
    public function register(): void
    {
        // IPN: VNPay server callback (no auth)
        add_action('wp_ajax_nopriv_cosiana_vnpay_ipn', [$this, 'handleIpn']);
        add_action('wp_ajax_cosiana_vnpay_ipn', [$this, 'handleIpn']);

        // Return: Browser redirect after payment (no auth)
        add_action('wp_ajax_nopriv_cosiana_vnpay_return', [$this, 'handleReturn']);
        add_action('wp_ajax_cosiana_vnpay_return', [$this, 'handleReturn']);
    }

    /**
     * IPN handler — VNPay server-to-server callback.
     *
     * VNPay sends GET params; we respond with JSON {RspCode, Message}.
     */
    public function handleIpn(): never
    {
        try {
            /** @var VnpayGateway $gateway */
            $gateway = $this->container->make(VnpayGateway::class);

            // VNPay sends parameters via GET
            $params = $this->sanitizeParams($_GET);

            $result = $gateway->handleIpn($params);

            wp_send_json($result);
        } catch (\Throwable $e) {
            /** @var Logger $logger */
            $logger = $this->container->make(Logger::class);
            $logger->error('VNPay IPN handler error', [
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
            ]);

            wp_send_json(['RspCode' => '99', 'Message' => 'Internal error']);
        }
    }

    /**
     * Return URL handler — browser redirect after customer completes (or cancels) payment.
     *
     * Renders a standalone thank-you / failure page (no WordPress admin UI).
     */
    public function handleReturn(): never
    {
        try {
            /** @var VnpayGateway $gateway */
            $gateway = $this->container->make(VnpayGateway::class);

            $params = $this->sanitizeParams($_GET);
            $result = $gateway->handleReturn($params);

            $this->renderReturnPage($result);
        } catch (\Throwable $e) {
            /** @var Logger $logger */
            $logger = $this->container->make(Logger::class);
            $logger->error('VNPay return handler error', [
                'error' => $e->getMessage(),
            ]);

            $this->renderReturnPage([
                'success' => false,
                'data'    => [
                    'error_code'    => '99',
                    'error_message' => 'Đã xảy ra lỗi hệ thống. Vui lòng liên hệ quản lý.',
                ],
            ]);
        }
    }

    /**
     * Sanitize incoming GET parameters — all values to string.
     *
     * @param array<string, mixed> $raw
     * @return array<string, string>
     */
    private function sanitizeParams(array $raw): array
    {
        $clean = [];
        foreach ($raw as $key => $value) {
            if (is_string($key) && str_starts_with($key, 'vnp_')) {
                $clean[$key] = sanitize_text_field((string) $value);
            }
        }
        return $clean;
    }

    /**
     * Render the public return page template and exit.
     *
     * @param array{success: bool, data: array<string, mixed>} $result
     */
    private function renderReturnPage(array $result): never
    {
        $success = $result['success'];
        $data    = $result['data'];

        // Set HTTP status
        if (!$success) {
            http_response_code(200); // Still 200 — it's a user-facing page
        }

        include COSIANA_RENTAL_DIR . 'templates/public/vnpay-return.php';
        exit;
    }
}
