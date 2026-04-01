<?php

declare(strict_types=1);

namespace Cosiana\Admin\Controllers;

use Cosiana\Core\Exceptions\BusinessException;
use Cosiana\Gateway\VnpayGateway;
use Cosiana\Repositories\ContractRepository;
use Cosiana\Repositories\InvoiceRepository;
use Cosiana\Repositories\TenantRepository;

/**
 * Public-facing controller for the tenant payment portal.
 *
 * URL: /thanh-toan/?token=xxx          → show unpaid invoices
 * URL: /thanh-toan/?token=xxx&pay=ID   → redirect to VNPay
 */
class TenantPortalController
{
    public function __construct(
        private readonly TenantRepository $tenantRepo,
        private readonly ContractRepository $contractRepo,
        private readonly InvoiceRepository $invoiceRepo,
        private readonly VnpayGateway $gateway,
    ) {
    }

    /**
     * Display the tenant's unpaid invoices.
     */
    public function index(): void
    {
        $tenant = $this->authenticateTenant();

        if ($tenant === null) {
            $this->renderError(
                __('Link không hợp lệ', 'cosiana-rental'),
                __('Vui lòng kiểm tra lại link thanh toán hoặc liên hệ quản lý.', 'cosiana-rental'),
            );
            return;
        }

        $invoices = $this->getUnpaidInvoices((int) $tenant['id']);

        $this->render('public/tenant-portal', [
            'tenant'   => $tenant,
            'invoices' => $invoices,
            'token'    => (string) $tenant['payment_token'],
        ]);
    }

    /**
     * Initiate a VNPay payment for a specific invoice.
     */
    public function pay(int $invoiceId): void
    {
        $tenant = $this->authenticateTenant();

        if ($tenant === null) {
            $this->renderError(
                __('Link không hợp lệ', 'cosiana-rental'),
                __('Vui lòng kiểm tra lại link thanh toán.', 'cosiana-rental'),
            );
            return;
        }

        // Verify the invoice belongs to this tenant
        $invoice = $this->invoiceRepo->find($invoiceId);

        if ($invoice === null) {
            $this->renderError(
                __('Không tìm thấy hóa đơn', 'cosiana-rental'),
                __('Hóa đơn không tồn tại hoặc đã bị xóa.', 'cosiana-rental'),
            );
            return;
        }

        // Verify invoice's contract belongs to this tenant
        $contract = $this->contractRepo->find((int) $invoice['contract_id']);

        if ($contract === null || (int) $contract['tenant_id'] !== (int) $tenant['id']) {
            $this->renderError(
                __('Truy cập bị từ chối', 'cosiana-rental'),
                __('Hóa đơn này không thuộc về bạn.', 'cosiana-rental'),
            );
            return;
        }

        // Verify invoice is payable
        $status = (string) ($invoice['status'] ?? '');
        if (!in_array($status, ['pending', 'partial'], true)) {
            $this->renderError(
                __('Hóa đơn không thể thanh toán', 'cosiana-rental'),
                sprintf(
                    __('Hóa đơn %s đã ở trạng thái: %s.', 'cosiana-rental'),
                    (string) $invoice['invoice_no'],
                    $status,
                ),
            );
            return;
        }

        try {
            $ipAddress = $this->getClientIp();
            $result = $this->gateway->createPaymentUrl($invoiceId, $ipAddress);

            // Redirect to VNPay
            wp_redirect($result['url']);
            exit;
        } catch (BusinessException $e) {
            $this->renderError(
                __('Lỗi tạo thanh toán', 'cosiana-rental'),
                $e->getMessage(),
            );
        }
    }

    /**
     * Authenticate tenant via payment_token in query string.
     *
     * @return array<string, mixed>|null
     */
    private function authenticateTenant(): ?array
    {
        $token = isset($_GET['token']) ? sanitize_text_field($_GET['token']) : '';

        if ($token === '') {
            return null;
        }

        return $this->tenantRepo->findByPaymentToken($token);
    }

    /**
     * Get all unpaid invoices for a tenant across all their contracts.
     *
     * @return array<int, array<string, mixed>>
     */
    private function getUnpaidInvoices(int $tenantId): array
    {
        // Find all contract IDs for this tenant
        $contracts = $this->contractRepo->findBy('tenant_id', $tenantId);

        if (empty($contracts)) {
            return [];
        }

        $contractIds = array_column($contracts, 'id');
        $allInvoices = [];

        foreach ($contractIds as $contractId) {
            $invoices = $this->invoiceRepo->findByContractId((int) $contractId);

            foreach ($invoices as $invoice) {
                $status = (string) ($invoice['status'] ?? '');
                if (in_array($status, ['pending', 'partial', 'overdue'], true)) {
                    $invoice['contract_no'] = '';
                    // Find the matching contract for display
                    foreach ($contracts as $c) {
                        if ((int) $c['id'] === (int) $invoice['contract_id']) {
                            $invoice['contract_no'] = (string) ($c['contract_no'] ?? '');
                            break;
                        }
                    }
                    $allInvoices[] = $invoice;
                }
            }
        }

        // Sort by due_date ascending
        usort($allInvoices, function (array $a, array $b): int {
            return strcmp((string) ($a['due_date'] ?? ''), (string) ($b['due_date'] ?? ''));
        });

        return $allInvoices;
    }

    /**
     * Render a template file with extracted variables.
     *
     * @param array<string, mixed> $data
     */
    private function render(string $template, array $data = []): void
    {
        extract($data, EXTR_SKIP);
        include COSIANA_RENTAL_DIR . 'templates/' . $template . '.php';
    }

    /**
     * Render a simple error page.
     */
    private function renderError(string $title, string $message): void
    {
        $this->render('public/portal-error', [
            'errorTitle'   => $title,
            'errorMessage' => $message,
        ]);
    }

    /**
     * Get the client's IP address.
     */
    private function getClientIp(): string
    {
        $headers = [
            'HTTP_X_FORWARDED_FOR',
            'HTTP_X_REAL_IP',
            'REMOTE_ADDR',
        ];

        foreach ($headers as $header) {
            if (!empty($_SERVER[$header])) {
                $ip = explode(',', (string) $_SERVER[$header])[0];
                $ip = trim($ip);
                if (filter_var($ip, FILTER_VALIDATE_IP)) {
                    return $ip;
                }
            }
        }

        return '127.0.0.1';
    }
}
