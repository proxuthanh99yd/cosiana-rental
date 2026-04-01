<?php

declare(strict_types=1);

namespace Cosiana\Admin\Controllers;

use Cosiana\Core\Exceptions\BusinessException;
use Cosiana\Export\ContractSettlementExport;
use Cosiana\Export\FinancialReportExport;
use Cosiana\Export\VnpayReconciliationExport;
use Cosiana\Repositories\PropertyRepository;

/**
 * Controller for export operations.
 */
class ExportController
{
    public function __construct(
        private readonly ContractSettlementExport $settlementExport,
        private readonly FinancialReportExport $financialExport,
        private readonly VnpayReconciliationExport $vnpayExport,
        private readonly PropertyRepository $propertyRepo,
    ) {
    }

    /**
     * Handle export requests.
     * URL: ?page=cosiana-rental-export&action={action}&format={format}&...
     */
    public function index(): void
    {
        // Verify user capability
        if (!current_user_can('manage_options')) {
            wp_die(__('You do not have permission to access this page.', 'cosiana-rental'));
        }

        $action = sanitize_text_field($_GET['action'] ?? '');
        $format = sanitize_text_field($_GET['format'] ?? 'excel');

        try {
            match ($action) {
                'contract-settlement' => $this->handleContractSettlement($format),
                'financial-report'    => $this->handleFinancialReport($format),
                'vnpay-reconciliation' => $this->handleVnpayReconciliation($format),
                default => $this->showExportPage(),
            };
        } catch (BusinessException $e) {
            wp_die(esc_html($e->getMessage()));
        } catch (\Throwable $e) {
            wp_die(esc_html__('Export failed. Please try again.', 'cosiana-rental') . ' ' . $e->getMessage());
        }
    }

    /**
     * Export contract settlement.
     */
    private function handleContractSettlement(string $format): void
    {
        // Verify nonce
        $nonce = sanitize_text_field($_GET['_wpnonce'] ?? '');
        if (!wp_verify_nonce($nonce, 'cosiana_export_settlement')) {
            wp_die(__('Security check failed.', 'cosiana-rental'));
        }

        $contractId = (int) ($_GET['id'] ?? 0);
        if ($contractId <= 0) {
            wp_die(__('Invalid contract ID.', 'cosiana-rental'));
        }

        if ($format === 'excel') {
            $this->settlementExport->export($contractId);
        } elseif ($format === 'pdf') {
            // TODO: Implement PDF export in Phase 3
            wp_die(__('PDF export is not yet available.', 'cosiana-rental'));
        } else {
            wp_die(__('Invalid export format.', 'cosiana-rental'));
        }
    }

    /**
     * Export financial report.
     */
    private function handleFinancialReport(string $format): void
    {
        // Verify nonce
        $nonce = sanitize_text_field($_GET['_wpnonce'] ?? '');
        if (!wp_verify_nonce($nonce, 'cosiana_export_financial')) {
            wp_die(__('Security check failed.', 'cosiana-rental'));
        }

        $fromDate = sanitize_text_field($_GET['from'] ?? '');
        $toDate = sanitize_text_field($_GET['to'] ?? '');
        $propertyId = !empty($_GET['property_id']) ? (int) $_GET['property_id'] : null;

        // Validate dates
        if (empty($fromDate) || empty($toDate)) {
            wp_die(__('Please specify date range.', 'cosiana-rental'));
        }

        if (!$this->isValidDate($fromDate) || !$this->isValidDate($toDate)) {
            wp_die(__('Invalid date format.', 'cosiana-rental'));
        }

        if ($format === 'excel') {
            $this->financialExport->export($fromDate, $toDate, $propertyId);
        } else {
            wp_die(__('Invalid export format.', 'cosiana-rental'));
        }
    }

    /**
     * Export VNPay reconciliation.
     */
    private function handleVnpayReconciliation(string $format): void
    {
        // Verify nonce
        $nonce = sanitize_text_field($_GET['_wpnonce'] ?? '');
        if (!wp_verify_nonce($nonce, 'cosiana_export_vnpay')) {
            wp_die(__('Security check failed.', 'cosiana-rental'));
        }

        $fromDate = sanitize_text_field($_GET['from'] ?? '');
        $toDate = sanitize_text_field($_GET['to'] ?? '');

        // Validate dates
        if (empty($fromDate) || empty($toDate)) {
            wp_die(__('Please specify date range.', 'cosiana-rental'));
        }

        if (!$this->isValidDate($fromDate) || !$this->isValidDate($toDate)) {
            wp_die(__('Invalid date format.', 'cosiana-rental'));
        }

        if ($format === 'excel') {
            $this->vnpayExport->export($fromDate, $toDate);
        } else {
            wp_die(__('Invalid export format.', 'cosiana-rental'));
        }
    }

    /**
     * Show export page with options.
     */
    private function showExportPage(): void
    {
        // Get all properties for dropdown
        $properties = $this->propertyRepo->all();

        // Default date range: current month
        $defaultFrom = wp_date('Y-m-01') ?: date('Y-m-01');
        $defaultTo = wp_date('Y-m-d') ?: date('Y-m-d');

        include COSIANA_RENTAL_DIR . 'templates/admin/export/index.php';
    }

    /**
     * Validate date format (Y-m-d).
     */
    private function isValidDate(string $date): bool
    {
        $d = \DateTime::createFromFormat('Y-m-d', $date);
        return $d !== false && $d->format('Y-m-d') === $date;
    }

    /**
     * Generate export URL for contract settlement.
     *
     * @param int $contractId
     * @param string $format 'excel' or 'pdf'
     */
    public static function getSettlementExportUrl(int $contractId, string $format = 'excel'): string
    {
        return wp_nonce_url(
            admin_url('admin.php?page=cosiana-rental-export&action=contract-settlement&format=' . $format . '&id=' . $contractId),
            'cosiana_export_settlement'
        );
    }

    /**
     * Generate export URL for financial report.
     */
    public static function getFinancialReportUrl(string $fromDate, string $toDate, ?int $propertyId = null): string
    {
        $url = admin_url('admin.php?page=cosiana-rental-export&action=financial-report&format=excel&from=' . $fromDate . '&to=' . $toDate);
        if ($propertyId !== null) {
            $url .= '&property_id=' . $propertyId;
        }
        return wp_nonce_url($url, 'cosiana_export_financial');
    }

    /**
     * Generate export URL for VNPay reconciliation.
     */
    public static function getVnpayReconciliationUrl(string $fromDate, string $toDate): string
    {
        return wp_nonce_url(
            admin_url('admin.php?page=cosiana-rental-export&action=vnpay-reconciliation&format=excel&from=' . $fromDate . '&to=' . $toDate),
            'cosiana_export_vnpay'
        );
    }
}
