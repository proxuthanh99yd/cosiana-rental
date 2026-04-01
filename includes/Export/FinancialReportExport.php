<?php

declare(strict_types=1);

namespace Cosiana\Export;

use Cosiana\Repositories\ContractRepository;
use Cosiana\Repositories\InvoiceRepository;
use Cosiana\Repositories\PaymentRepository;
use Cosiana\Repositories\RefundRepository;
use Cosiana\Repositories\PropertyRepository;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

/**
 * Export service for financial summary reports.
 *
 * Generates Excel file with:
 * - Sheet 1: Summary (totals for the period)
 * - Sheet 2: Revenue by payment method
 * - Sheet 3: Outstanding invoices
 * - Sheet 4: Contract activity (new, terminated, expired)
 * - Sheet 5: Deposit & Refund summary
 */
class FinancialReportExport extends ExportService
{
    public function __construct(
        private readonly ContractRepository $contractRepo,
        private readonly InvoiceRepository $invoiceRepo,
        private readonly PaymentRepository $paymentRepo,
        private readonly RefundRepository $refundRepo,
        private readonly PropertyRepository $propertyRepo,
    ) {
    }

    /**
     * Generate and stream Excel financial report.
     *
     * @param string $fromDate Start date (Y-m-d)
     * @param string $toDate End date (Y-m-d)
     * @param int|null $propertyId Filter by property (optional)
     */
    public function export(string $fromDate, string $toDate, ?int $propertyId = null): void
    {
        // Fetch all data for the period
        $data = $this->fetchReportData($fromDate, $toDate, $propertyId);

        // Create spreadsheet
        $this->createSpreadsheet();

        // Build sheets
        $this->buildSummarySheet($data, $fromDate, $toDate, $propertyId);
        $this->buildRevenueByMethodSheet($data);
        $this->buildOutstandingSheet($data);
        $this->buildContractActivitySheet($data);
        $this->buildDepositRefundSheet($data);

        // Remove default empty sheet
        $sheetToRemove = $this->spreadsheet->getSheetByName('Worksheet');
        if ($sheetToRemove !== null) {
            $this->spreadsheet->removeSheetByIndex($this->spreadsheet->getIndex($sheetToRemove));
        }

        // Set active sheet to first
        $this->spreadsheet->setActiveSheetIndex(0);

        // Generate filename and stream
        $periodLabel = str_replace('-', '', $fromDate) . '_' . str_replace('-', '', $toDate);
        $filename = $this->generateFilename('BaoCaoTaiChinh', $periodLabel, 'xlsx');
        $this->streamExcel($filename);
    }

    /**
     * Fetch all report data for the period.
     *
     * @return array<string, mixed>
     */
    private function fetchReportData(string $fromDate, string $toDate, ?int $propertyId): array
    {
        global $wpdb;
        $prefix = $this->getTablePrefix();

        // Build property filter JOIN if needed
        $propertyJoin = '';
        $propertyWhere = '';
        if ($propertyId !== null) {
            $propertyJoin = "
                JOIN {$prefix}units u ON c.unit_id = u.id
                JOIN {$prefix}room_types rt ON u.room_type_id = rt.id
            ";
            $propertyWhere = $wpdb->prepare(' AND rt.property_id = %d', $propertyId);
        }

        // 1. Revenue by payment method (verified payments in period)
        $revenueByMethod = $wpdb->get_results($wpdb->prepare(
            "SELECT
                p.method,
                COUNT(*) as count,
                SUM(p.amount) as total
             FROM {$prefix}payments p
             JOIN {$prefix}invoices i ON p.invoice_id = i.id
             JOIN {$prefix}contracts c ON i.contract_id = c.id
             {$propertyJoin}
             WHERE p.status = 'verified'
               AND p.verified_at BETWEEN %s AND %s
               AND p.deleted_at IS NULL
               {$propertyWhere}
             GROUP BY p.method",
            $fromDate . ' 00:00:00',
            $toDate . ' 23:59:59'
        ), ARRAY_A) ?: [];

        // 2. Total revenue
        $totalRevenue = array_sum(array_column($revenueByMethod, 'total'));
        $totalPaymentCount = array_sum(array_column($revenueByMethod, 'count'));

        // 3. Outstanding invoices (not paid, not voided)
        $outstandingInvoices = $wpdb->get_results($wpdb->prepare(
            "SELECT
                i.id,
                i.invoice_no,
                i.type,
                i.total_amount,
                i.paid_amount,
                i.deposit_applied_amount,
                i.due_date,
                i.status,
                c.contract_no,
                c.id as contract_id
             FROM {$prefix}invoices i
             JOIN {$prefix}contracts c ON i.contract_id = c.id
             {$propertyJoin}
             WHERE i.status IN ('pending', 'partial', 'overdue')
               AND i.deleted_at IS NULL
               AND c.deleted_at IS NULL
               {$propertyWhere}
             ORDER BY i.due_date ASC",
            []
        ), ARRAY_A) ?: [];

        $totalOutstanding = 0;
        foreach ($outstandingInvoices as $inv) {
            $remaining = (int) $inv['total_amount'] - (int) $inv['paid_amount'] - (int) $inv['deposit_applied_amount'];
            $totalOutstanding += max(0, $remaining);
        }

        // 4. Contract activity in period
        $newContracts = $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*)
             FROM {$prefix}contracts c
             {$propertyJoin}
             WHERE c.status = 'active'
               AND c.created_at BETWEEN %s AND %s
               AND c.deleted_at IS NULL
               {$propertyWhere}",
            $fromDate . ' 00:00:00',
            $toDate . ' 23:59:59'
        )) ?: 0;

        $terminatedContracts = $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*)
             FROM {$prefix}contracts c
             {$propertyJoin}
             WHERE c.status = 'terminated'
               AND c.updated_at BETWEEN %s AND %s
               AND c.deleted_at IS NULL
               {$propertyWhere}",
            $fromDate . ' 00:00:00',
            $toDate . ' 23:59:59'
        )) ?: 0;

        $expiredContracts = $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*)
             FROM {$prefix}contracts c
             {$propertyJoin}
             WHERE c.status = 'expired'
               AND c.updated_at BETWEEN %s AND %s
               AND c.deleted_at IS NULL
               {$propertyWhere}",
            $fromDate . ' 00:00:00',
            $toDate . ' 23:59:59'
        )) ?: 0;

        // 5. Active contracts count (snapshot)
        $activeContracts = $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*)
             FROM {$prefix}contracts c
             {$propertyJoin}
             WHERE c.status = 'active'
               AND c.deleted_at IS NULL
               {$propertyWhere}",
            []
        )) ?: 0;

        // 6. Deposit collected in period
        $depositCollected = $wpdb->get_var($wpdb->prepare(
            "SELECT COALESCE(SUM(p.amount), 0)
             FROM {$prefix}payments p
             JOIN {$prefix}invoices i ON p.invoice_id = i.id
             JOIN {$prefix}contracts c ON i.contract_id = c.id
             {$propertyJoin}
             WHERE i.type = 'deposit'
               AND p.status = 'verified'
               AND p.verified_at BETWEEN %s AND %s
               AND p.deleted_at IS NULL
               {$propertyWhere}",
            $fromDate . ' 00:00:00',
            $toDate . ' 23:59:59'
        )) ?: 0;

        // 7. Rent collected in period
        $rentCollected = $wpdb->get_var($wpdb->prepare(
            "SELECT COALESCE(SUM(p.amount), 0)
             FROM {$prefix}payments p
             JOIN {$prefix}invoices i ON p.invoice_id = i.id
             JOIN {$prefix}contracts c ON i.contract_id = c.id
             {$propertyJoin}
             WHERE i.type IN ('rent', 'adjustment')
               AND p.status = 'verified'
               AND p.verified_at BETWEEN %s AND %s
               AND p.deleted_at IS NULL
               {$propertyWhere}",
            $fromDate . ' 00:00:00',
            $toDate . ' 23:59:59'
        )) ?: 0;

        // 8. Refunds in period
        $refunds = $wpdb->get_results($wpdb->prepare(
            "SELECT
                r.id,
                r.amount,
                r.method,
                r.status,
                r.reason,
                r.created_at,
                c.contract_no
             FROM {$prefix}refunds r
             JOIN {$prefix}contracts c ON r.contract_id = c.id
             {$propertyJoin}
             WHERE r.created_at BETWEEN %s AND %s
               {$propertyWhere}
             ORDER BY r.created_at DESC",
            $fromDate . ' 00:00:00',
            $toDate . ' 23:59:59'
        ), ARRAY_A) ?: [];

        $totalRefunded = 0;
        foreach ($refunds as $r) {
            if ($r['status'] === 'completed') {
                $totalRefunded += (int) $r['amount'];
            }
        }

        // 9. Total deposit held (active contracts)
        $totalDepositHeld = $wpdb->get_var($wpdb->prepare(
            "SELECT COALESCE(SUM(c.refundable_amount), 0)
             FROM {$prefix}contracts c
             {$propertyJoin}
             WHERE c.status = 'active'
               AND c.deleted_at IS NULL
               {$propertyWhere}",
            []
        )) ?: 0;

        // 10. Invoices generated in period
        $invoicesGenerated = $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*)
             FROM {$prefix}invoices i
             JOIN {$prefix}contracts c ON i.contract_id = c.id
             {$propertyJoin}
             WHERE i.created_at BETWEEN %s AND %s
               AND i.deleted_at IS NULL
               {$propertyWhere}",
            $fromDate . ' 00:00:00',
            $toDate . ' 23:59:59'
        )) ?: 0;

        $invoicedAmount = $wpdb->get_var($wpdb->prepare(
            "SELECT COALESCE(SUM(i.total_amount), 0)
             FROM {$prefix}invoices i
             JOIN {$prefix}contracts c ON i.contract_id = c.id
             {$propertyJoin}
             WHERE i.created_at BETWEEN %s AND %s
               AND i.deleted_at IS NULL
               {$propertyWhere}",
            $fromDate . ' 00:00:00',
            $toDate . ' 23:59:59'
        )) ?: 0;

        // Get property name if filtered
        $propertyName = null;
        if ($propertyId !== null) {
            $property = $this->propertyRepo->find($propertyId);
            $propertyName = $property['name'] ?? null;
        }

        return [
            'revenueByMethod'      => $revenueByMethod,
            'totalRevenue'         => (int) $totalRevenue,
            'totalPaymentCount'    => (int) $totalPaymentCount,
            'outstandingInvoices'  => $outstandingInvoices,
            'totalOutstanding'     => (int) $totalOutstanding,
            'newContracts'         => (int) $newContracts,
            'terminatedContracts'  => (int) $terminatedContracts,
            'expiredContracts'     => (int) $expiredContracts,
            'activeContracts'      => (int) $activeContracts,
            'depositCollected'     => (int) $depositCollected,
            'rentCollected'        => (int) $rentCollected,
            'refunds'              => $refunds,
            'totalRefunded'        => (int) $totalRefunded,
            'totalDepositHeld'     => (int) $totalDepositHeld,
            'invoicesGenerated'    => (int) $invoicesGenerated,
            'invoicedAmount'       => (int) $invoicedAmount,
            'propertyName'         => $propertyName,
        ];
    }

    /**
     * Get table prefix.
     */
    private function getTablePrefix(): string
    {
        $dbConfig = require dirname(__DIR__, 2) . '/config/database.php';
        global $wpdb;
        return $wpdb->prefix . $dbConfig['prefix'];
    }

    /**
     * Sheet 1: Summary.
     */
    private function buildSummarySheet(array $data, string $fromDate, string $toDate, ?int $propertyId): void
    {
        $sheet = $this->addSheet('Tổng quan');
        $row = 1;

        // Title
        $sheet->setCellValue('A' . $row, 'BÁO CÁO TÀI CHÍNH TỔNG HỢP');
        $this->applyTitleStyle($sheet, 'A' . $row . ':C' . $row);
        $row += 2;

        // Period info
        $row = $this->writeSectionHeader($sheet, $row, 'THÔNG TIN BÁO CÁO', 'A', 'C');
        $this->writeLabelValue($sheet, $row, 'Kỳ báo cáo:', $this->formatDate($fromDate) . ' - ' . $this->formatDate($toDate));
        $row++;
        $this->writeLabelValue($sheet, $row, 'Tòa nhà:', $data['propertyName'] ?? 'Tất cả');
        $row++;
        $this->writeLabelValue($sheet, $row, 'Ngày xuất:', $this->formatDate(wp_date('Y-m-d') ?: date('Y-m-d')));
        $row += 2;

        // Revenue summary
        $row = $this->writeSectionHeader($sheet, $row, 'DOANH THU', 'A', 'C');
        $this->writeLabelValue($sheet, $row, 'Tổng doanh thu trong kỳ:', $this->formatMoney($data['totalRevenue']));
        $row++;
        $this->writeLabelValue($sheet, $row, 'Số lượng thanh toán:', (string) $data['totalPaymentCount']);
        $row++;
        $this->writeLabelValue($sheet, $row, '- Thu từ tiền cọc:', $this->formatMoney($data['depositCollected']));
        $row++;
        $this->writeLabelValue($sheet, $row, '- Thu từ tiền thuê:', $this->formatMoney($data['rentCollected']));
        $row += 2;

        // Invoicing
        $row = $this->writeSectionHeader($sheet, $row, 'HÓA ĐƠN', 'A', 'C');
        $this->writeLabelValue($sheet, $row, 'Số hóa đơn phát sinh:', (string) $data['invoicesGenerated']);
        $row++;
        $this->writeLabelValue($sheet, $row, 'Tổng giá trị hóa đơn:', $this->formatMoney($data['invoicedAmount']));
        $row++;
        $this->writeLabelValue($sheet, $row, 'Công nợ chưa thu:', $this->formatMoney($data['totalOutstanding']));
        $sheet->getStyle('B' . $row)->getFont()->getColor()->setRGB('D63638');
        $row += 2;

        // Contracts
        $row = $this->writeSectionHeader($sheet, $row, 'HỢP ĐỒNG', 'A', 'C');
        $this->writeLabelValue($sheet, $row, 'Hợp đồng đang hoạt động:', (string) $data['activeContracts']);
        $row++;
        $this->writeLabelValue($sheet, $row, 'Hợp đồng mới trong kỳ:', (string) $data['newContracts']);
        $row++;
        $this->writeLabelValue($sheet, $row, 'Hợp đồng kết thúc trong kỳ:', (string) ($data['terminatedContracts'] + $data['expiredContracts']));
        $row += 2;

        // Deposits
        $row = $this->writeSectionHeader($sheet, $row, 'TIỀN CỌC', 'A', 'C');
        $this->writeLabelValue($sheet, $row, 'Tổng tiền cọc đang giữ:', $this->formatMoney($data['totalDepositHeld']));
        $row++;
        $this->writeLabelValue($sheet, $row, 'Hoàn cọc trong kỳ:', $this->formatMoney($data['totalRefunded']));

        // Column widths
        $this->setColumnWidths($sheet, ['A' => 30, 'B' => 25, 'C' => 15]);
    }

    /**
     * Sheet 2: Revenue by payment method.
     */
    private function buildRevenueByMethodSheet(array $data): void
    {
        $sheet = $this->addSheet('Doanh thu theo PT');
        $row = 1;

        // Title
        $sheet->setCellValue('A' . $row, 'DOANH THU THEO PHƯƠNG THỨC THANH TOÁN');
        $this->applyTitleStyle($sheet, 'A' . $row . ':C' . $row);
        $row += 2;

        // Headers
        $sheet->setCellValue('A' . $row, 'Phương thức');
        $sheet->setCellValue('B' . $row, 'Số lượng');
        $sheet->setCellValue('C' . $row, 'Tổng tiền');
        $this->applyHeaderStyle($sheet, 'A' . $row . ':C' . $row);
        $row++;

        if (empty($data['revenueByMethod'])) {
            $sheet->setCellValue('A' . $row, 'Không có dữ liệu');
            $sheet->mergeCells('A' . $row . ':C' . $row);
        } else {
            foreach ($data['revenueByMethod'] as $item) {
                $sheet->setCellValue('A' . $row, $this->translatePaymentMethod((string) ($item['method'] ?? '')));
                $sheet->setCellValue('B' . $row, (int) ($item['count'] ?? 0));
                $sheet->setCellValue('C' . $row, (int) ($item['total'] ?? 0));
                $row++;
            }

            // Total row
            $sheet->setCellValue('A' . $row, 'Tổng cộng');
            $sheet->setCellValue('B' . $row, $data['totalPaymentCount']);
            $sheet->setCellValue('C' . $row, $data['totalRevenue']);
            $sheet->getStyle('A' . $row . ':C' . $row)->getFont()->setBold(true);
        }

        // Styles
        $lastRow = $row;
        $this->applyTableStyle($sheet, 'A3:C' . $lastRow);
        $this->applyMoneyFormat($sheet, 'C4:C' . $lastRow);
        $this->setColumnWidths($sheet, ['A' => 20, 'B' => 12, 'C' => 20]);
    }

    /**
     * Sheet 3: Outstanding invoices.
     */
    private function buildOutstandingSheet(array $data): void
    {
        $sheet = $this->addSheet('Công nợ');
        $row = 1;

        // Title
        $sheet->setCellValue('A' . $row, 'DANH SÁCH CÔNG NỢ CHƯA THU');
        $this->applyTitleStyle($sheet, 'A' . $row . ':H' . $row);
        $row += 2;

        // Headers
        $headers = ['STT', 'Số HĐ', 'Hợp đồng', 'Loại', 'Tổng tiền', 'Đã TT', 'Còn lại', 'Hạn TT'];
        $col = 'A';
        foreach ($headers as $header) {
            $sheet->setCellValue($col . $row, $header);
            $col++;
        }
        $this->applyHeaderStyle($sheet, 'A' . $row . ':H' . $row);
        $row++;

        if (empty($data['outstandingInvoices'])) {
            $sheet->setCellValue('A' . $row, 'Không có công nợ');
            $sheet->mergeCells('A' . $row . ':H' . $row);
            $sheet->getStyle('A' . $row)->getAlignment()->setHorizontal(\PhpOffice\PhpSpreadsheet\Style\Alignment::HORIZONTAL_CENTER);
        } else {
            $stt = 1;
            $totalRemaining = 0;
            foreach ($data['outstandingInvoices'] as $inv) {
                $remaining = (int) $inv['total_amount'] - (int) $inv['paid_amount'] - (int) $inv['deposit_applied_amount'];
                $totalRemaining += max(0, $remaining);

                $sheet->setCellValue('A' . $row, $stt);
                $sheet->setCellValue('B' . $row, (string) ($inv['invoice_no'] ?? '-'));
                $sheet->setCellValue('C' . $row, (string) ($inv['contract_no'] ?? '-'));
                $sheet->setCellValue('D' . $row, $this->translateInvoiceType((string) ($inv['type'] ?? '')));
                $sheet->setCellValue('E' . $row, (int) $inv['total_amount']);
                $sheet->setCellValue('F' . $row, (int) $inv['paid_amount'] + (int) $inv['deposit_applied_amount']);
                $sheet->setCellValue('G' . $row, max(0, $remaining));
                $sheet->setCellValue('H' . $row, $this->formatDate($inv['due_date'] ?? null));

                // Highlight overdue
                if (($inv['status'] ?? '') === 'overdue') {
                    $sheet->getStyle('A' . $row . ':H' . $row)->getFont()->getColor()->setRGB('D63638');
                }

                $stt++;
                $row++;
            }

            // Total row
            $sheet->setCellValue('A' . $row, '');
            $sheet->setCellValue('F' . $row, 'Tổng cộng:');
            $sheet->setCellValue('G' . $row, $totalRemaining);
            $sheet->getStyle('F' . $row . ':G' . $row)->getFont()->setBold(true);
        }

        // Styles
        $lastRow = $row;
        $this->applyTableStyle($sheet, 'A3:H' . $lastRow);
        $this->applyMoneyFormat($sheet, 'E4:G' . $lastRow);
        $this->setColumnWidths($sheet, [
            'A' => 6, 'B' => 15, 'C' => 18, 'D' => 12,
            'E' => 15, 'F' => 15, 'G' => 15, 'H' => 12,
        ]);
    }

    /**
     * Sheet 4: Contract activity.
     */
    private function buildContractActivitySheet(array $data): void
    {
        $sheet = $this->addSheet('Hợp đồng');
        $row = 1;

        // Title
        $sheet->setCellValue('A' . $row, 'THỐNG KÊ HỢP ĐỒNG');
        $this->applyTitleStyle($sheet, 'A' . $row . ':B' . $row);
        $row += 2;

        // Summary
        $sheet->setCellValue('A' . $row, 'Loại');
        $sheet->setCellValue('B' . $row, 'Số lượng');
        $this->applyHeaderStyle($sheet, 'A' . $row . ':B' . $row);
        $row++;

        $items = [
            ['Hợp đồng đang hoạt động', $data['activeContracts']],
            ['Hợp đồng mới trong kỳ', $data['newContracts']],
            ['Hợp đồng terminated trong kỳ', $data['terminatedContracts']],
            ['Hợp đồng expired trong kỳ', $data['expiredContracts']],
        ];

        foreach ($items as $item) {
            $sheet->setCellValue('A' . $row, $item[0]);
            $sheet->setCellValue('B' . $row, $item[1]);
            $row++;
        }

        // Styles
        $lastRow = $row - 1;
        $this->applyTableStyle($sheet, 'A3:B' . $lastRow);
        $this->setColumnWidths($sheet, ['A' => 35, 'B' => 15]);
    }

    /**
     * Sheet 5: Deposit & Refund.
     */
    private function buildDepositRefundSheet(array $data): void
    {
        $sheet = $this->addSheet('Cọc & Hoàn cọc');
        $row = 1;

        // Title
        $sheet->setCellValue('A' . $row, 'TIỀN CỌC VÀ HOÀN CỌC');
        $this->applyTitleStyle($sheet, 'A' . $row . ':B' . $row);
        $row += 2;

        // Summary section
        $row = $this->writeSectionHeader($sheet, $row, 'TỔNG QUAN', 'A', 'B');
        $this->writeLabelValue($sheet, $row, 'Cọc thu trong kỳ:', $this->formatMoney($data['depositCollected']));
        $row++;
        $this->writeLabelValue($sheet, $row, 'Hoàn cọc trong kỳ:', $this->formatMoney($data['totalRefunded']));
        $row++;
        $this->writeLabelValue($sheet, $row, 'Tổng cọc đang giữ:', $this->formatMoney($data['totalDepositHeld']));
        $row += 2;

        // Refund details
        if (!empty($data['refunds'])) {
            $row = $this->writeSectionHeader($sheet, $row, 'CHI TIẾT HOÀN CỌC TRONG KỲ', 'A', 'E');

            $sheet->setCellValue('A' . $row, 'Ngày');
            $sheet->setCellValue('B' . $row, 'Hợp đồng');
            $sheet->setCellValue('C' . $row, 'Số tiền');
            $sheet->setCellValue('D' . $row, 'Phương thức');
            $sheet->setCellValue('E' . $row, 'Trạng thái');
            $this->applyHeaderStyle($sheet, 'A' . $row . ':E' . $row);
            $row++;

            foreach ($data['refunds'] as $refund) {
                $sheet->setCellValue('A' . $row, $this->formatDateTime($refund['created_at'] ?? null));
                $sheet->setCellValue('B' . $row, (string) ($refund['contract_no'] ?? '-'));
                $sheet->setCellValue('C' . $row, (int) ($refund['amount'] ?? 0));
                $sheet->setCellValue('D' . $row, $this->translatePaymentMethod((string) ($refund['method'] ?? '')));
                $sheet->setCellValue('E' . $row, $this->translateStatus((string) ($refund['status'] ?? ''), 'refund'));
                $row++;
            }

            $this->applyMoneyFormat($sheet, 'C' . ($row - count($data['refunds'])) . ':C' . ($row - 1));
        }

        // Column widths
        $this->setColumnWidths($sheet, ['A' => 20, 'B' => 18, 'C' => 15, 'D' => 15, 'E' => 15]);
    }
}
