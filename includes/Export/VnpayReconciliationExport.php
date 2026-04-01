<?php

declare(strict_types=1);

namespace Cosiana\Export;

use Cosiana\Repositories\VnpayTransactionRepository;
use Cosiana\Repositories\PaymentRepository;
use Cosiana\Repositories\InvoiceRepository;
use Cosiana\Repositories\ContractRepository;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

/**
 * Export service for VNPay transaction reconciliation.
 *
 * Generates Excel file with:
 * - Sheet 1: Summary (totals, success/failed counts)
 * - Sheet 2: All transactions detail
 * - Sheet 3: Successful transactions (for bank reconciliation)
 * - Sheet 4: Failed/pending transactions
 */
class VnpayReconciliationExport extends ExportService
{
    public function __construct(
        private readonly VnpayTransactionRepository $vnpayRepo,
        private readonly PaymentRepository $paymentRepo,
        private readonly InvoiceRepository $invoiceRepo,
        private readonly ContractRepository $contractRepo,
    ) {
    }

    /**
     * Generate and stream Excel VNPay reconciliation report.
     *
     * @param string $fromDate Start date (Y-m-d)
     * @param string $toDate End date (Y-m-d)
     */
    public function export(string $fromDate, string $toDate): void
    {
        // Fetch all transactions for the period
        $data = $this->fetchTransactionData($fromDate, $toDate);

        // Create spreadsheet
        $this->createSpreadsheet();

        // Build sheets
        $this->buildSummarySheet($data, $fromDate, $toDate);
        $this->buildAllTransactionsSheet($data);
        $this->buildSuccessfulSheet($data);
        $this->buildFailedPendingSheet($data);

        // Remove default empty sheet
        $sheetToRemove = $this->spreadsheet->getSheetByName('Worksheet');
        if ($sheetToRemove !== null) {
            $this->spreadsheet->removeSheetByIndex($this->spreadsheet->getIndex($sheetToRemove));
        }

        // Set active sheet to first
        $this->spreadsheet->setActiveSheetIndex(0);

        // Generate filename and stream
        $periodLabel = str_replace('-', '', $fromDate) . '_' . str_replace('-', '', $toDate);
        $filename = $this->generateFilename('DoiSoat_VNPay', $periodLabel, 'xlsx');
        $this->streamExcel($filename);
    }

    /**
     * Fetch all VNPay transaction data for the period.
     *
     * @return array<string, mixed>
     */
    private function fetchTransactionData(string $fromDate, string $toDate): array
    {
        global $wpdb;
        $prefix = $this->getTablePrefix();

        // Get all transactions in period
        $transactions = $wpdb->get_results($wpdb->prepare(
            "SELECT
                vt.*,
                i.invoice_no,
                c.contract_no,
                t.name as tenant_name
             FROM {$prefix}vnpay_transactions vt
             LEFT JOIN {$prefix}invoices i ON vt.invoice_id = i.id
             LEFT JOIN {$prefix}contracts c ON i.contract_id = c.id
             LEFT JOIN {$prefix}tenants t ON c.tenant_id = t.id
             WHERE vt.created_at BETWEEN %s AND %s
             ORDER BY vt.created_at DESC",
            $fromDate . ' 00:00:00',
            $toDate . ' 23:59:59'
        ), ARRAY_A) ?: [];

        // Calculate statistics
        $successful = [];
        $failed = [];
        $pending = [];
        $totalSuccess = 0;
        $totalFailed = 0;

        foreach ($transactions as $tx) {
            $status = (string) ($tx['status'] ?? 'pending');
            $amount = (int) ($tx['amount'] ?? 0);

            if ($status === 'paid') {
                $successful[] = $tx;
                $totalSuccess += $amount;
            } elseif (in_array($status, ['failed', 'expired', 'cancelled'], true)) {
                $failed[] = $tx;
                $totalFailed += $amount;
            } else {
                $pending[] = $tx;
            }
        }

        // Group by bank
        $byBank = [];
        foreach ($successful as $tx) {
            $bank = (string) ($tx['vnp_bank_code'] ?? 'Unknown');
            if (!isset($byBank[$bank])) {
                $byBank[$bank] = ['count' => 0, 'total' => 0];
            }
            $byBank[$bank]['count']++;
            $byBank[$bank]['total'] += (int) ($tx['amount'] ?? 0);
        }

        return [
            'transactions' => $transactions,
            'successful'   => $successful,
            'failed'       => $failed,
            'pending'      => $pending,
            'totalSuccess' => $totalSuccess,
            'totalFailed'  => $totalFailed,
            'byBank'       => $byBank,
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
    private function buildSummarySheet(array $data, string $fromDate, string $toDate): void
    {
        $sheet = $this->addSheet('Tổng quan');
        $row = 1;

        // Title
        $sheet->setCellValue('A' . $row, 'BÁO CÁO ĐỐI SOÁT VNPAY');
        $this->applyTitleStyle($sheet, 'A' . $row . ':C' . $row);
        $row += 2;

        // Period info
        $row = $this->writeSectionHeader($sheet, $row, 'THÔNG TIN BÁO CÁO', 'A', 'C');
        $this->writeLabelValue($sheet, $row, 'Kỳ đối soát:', $this->formatDate($fromDate) . ' - ' . $this->formatDate($toDate));
        $row++;
        $this->writeLabelValue($sheet, $row, 'Ngày xuất:', $this->formatDate(wp_date('Y-m-d') ?: date('Y-m-d')));
        $row += 2;

        // Transaction summary
        $row = $this->writeSectionHeader($sheet, $row, 'THỐNG KÊ GIAO DỊCH', 'A', 'C');
        $this->writeLabelValue($sheet, $row, 'Tổng số giao dịch:', (string) count($data['transactions']));
        $row++;
        $this->writeLabelValue($sheet, $row, 'Giao dịch thành công:', (string) count($data['successful']));
        $sheet->getStyle('B' . $row)->getFont()->getColor()->setRGB('00A32A');
        $row++;
        $this->writeLabelValue($sheet, $row, 'Giao dịch thất bại:', (string) count($data['failed']));
        $sheet->getStyle('B' . $row)->getFont()->getColor()->setRGB('D63638');
        $row++;
        $this->writeLabelValue($sheet, $row, 'Giao dịch đang chờ:', (string) count($data['pending']));
        $sheet->getStyle('B' . $row)->getFont()->getColor()->setRGB('996800');
        $row += 2;

        // Amount summary
        $row = $this->writeSectionHeader($sheet, $row, 'SỐ TIỀN', 'A', 'C');
        $this->writeLabelValue($sheet, $row, 'Tổng thu thành công:', $this->formatMoney($data['totalSuccess']));
        $sheet->getStyle('B' . $row)->getFont()->getColor()->setRGB('00A32A');
        $row++;
        $this->writeLabelValue($sheet, $row, 'Tổng thất bại (không thu):', $this->formatMoney($data['totalFailed']));
        $sheet->getStyle('B' . $row)->getFont()->getColor()->setRGB('D63638');
        $row += 2;

        // By bank
        if (!empty($data['byBank'])) {
            $row = $this->writeSectionHeader($sheet, $row, 'THEO NGÂN HÀNG', 'A', 'C');

            $sheet->setCellValue('A' . $row, 'Ngân hàng');
            $sheet->setCellValue('B' . $row, 'Số GD');
            $sheet->setCellValue('C' . $row, 'Tổng tiền');
            $this->applyHeaderStyle($sheet, 'A' . $row . ':C' . $row);
            $row++;

            foreach ($data['byBank'] as $bank => $stats) {
                $sheet->setCellValue('A' . $row, $bank);
                $sheet->setCellValue('B' . $row, $stats['count']);
                $sheet->setCellValue('C' . $row, $stats['total']);
                $row++;
            }

            $this->applyMoneyFormat($sheet, 'C' . ($row - count($data['byBank'])) . ':C' . ($row - 1));
        }

        // Column widths
        $this->setColumnWidths($sheet, ['A' => 30, 'B' => 20, 'C' => 20]);
    }

    /**
     * Sheet 2: All transactions.
     */
    private function buildAllTransactionsSheet(array $data): void
    {
        $sheet = $this->addSheet('Tất cả GD');
        $row = 1;

        // Title
        $sheet->setCellValue('A' . $row, 'TẤT CẢ GIAO DỊCH VNPAY');
        $this->applyTitleStyle($sheet, 'A' . $row . ':K' . $row);
        $row += 2;

        // Headers
        $headers = [
            'STT', 'Mã GD', 'Số tiền', 'Ngân hàng', 'Mã VNPay',
            'Response', 'Trạng thái', 'Hóa đơn', 'Hợp đồng', 'Ngày tạo', 'Ngày TT'
        ];
        $col = 'A';
        foreach ($headers as $header) {
            $sheet->setCellValue($col . $row, $header);
            $col++;
        }
        $this->applyHeaderStyle($sheet, 'A' . $row . ':K' . $row);
        $row++;

        if (empty($data['transactions'])) {
            $sheet->setCellValue('A' . $row, 'Không có giao dịch nào');
            $sheet->mergeCells('A' . $row . ':K' . $row);
            $sheet->getStyle('A' . $row)->getAlignment()->setHorizontal(\PhpOffice\PhpSpreadsheet\Style\Alignment::HORIZONTAL_CENTER);
        } else {
            $stt = 1;
            foreach ($data['transactions'] as $tx) {
                $sheet->setCellValue('A' . $row, $stt);
                $sheet->setCellValue('B' . $row, (string) ($tx['txn_ref'] ?? '-'));
                $sheet->setCellValue('C' . $row, (int) ($tx['amount'] ?? 0));
                $sheet->setCellValue('D' . $row, (string) ($tx['vnp_bank_code'] ?? '-'));
                $sheet->setCellValue('E' . $row, (string) ($tx['vnp_transaction_no'] ?? '-'));
                $sheet->setCellValue('F' . $row, (string) ($tx['vnp_response_code'] ?? '-'));
                $sheet->setCellValue('G' . $row, $this->translateVnpayStatus((string) ($tx['status'] ?? '')));
                $sheet->setCellValue('H' . $row, (string) ($tx['invoice_no'] ?? '-'));
                $sheet->setCellValue('I' . $row, (string) ($tx['contract_no'] ?? '-'));
                $sheet->setCellValue('J' . $row, $this->formatDateTime($tx['created_at'] ?? null));
                $sheet->setCellValue('K' . $row, $this->formatDateTime($tx['paid_at'] ?? null));

                // Color status
                $status = (string) ($tx['status'] ?? '');
                if ($status === 'paid') {
                    $sheet->getStyle('G' . $row)->getFont()->getColor()->setRGB('00A32A');
                } elseif (in_array($status, ['failed', 'expired', 'cancelled'], true)) {
                    $sheet->getStyle('G' . $row)->getFont()->getColor()->setRGB('D63638');
                } else {
                    $sheet->getStyle('G' . $row)->getFont()->getColor()->setRGB('996800');
                }

                $stt++;
                $row++;
            }
        }

        // Styles
        $lastRow = $row - 1;
        $this->applyTableStyle($sheet, 'A3:K' . $lastRow);
        $this->applyMoneyFormat($sheet, 'C4:C' . $lastRow);
        $this->setColumnWidths($sheet, [
            'A' => 6, 'B' => 20, 'C' => 15, 'D' => 12, 'E' => 18,
            'F' => 10, 'G' => 15, 'H' => 15, 'I' => 18, 'J' => 18, 'K' => 18,
        ]);
    }

    /**
     * Sheet 3: Successful transactions.
     */
    private function buildSuccessfulSheet(array $data): void
    {
        $sheet = $this->addSheet('GD Thành công');
        $row = 1;

        // Title
        $sheet->setCellValue('A' . $row, 'GIAO DỊCH THÀNH CÔNG (ĐỐI SOÁT NGÂN HÀNG)');
        $this->applyTitleStyle($sheet, 'A' . $row . ':I' . $row);
        $row++;

        $sheet->setCellValue('A' . $row, 'Tổng số: ' . count($data['successful']) . ' giao dịch | Tổng tiền: ' . $this->formatMoney($data['totalSuccess']));
        $sheet->mergeCells('A' . $row . ':I' . $row);
        $sheet->getStyle('A' . $row)->getFont()->setBold(true);
        $row += 2;

        // Headers
        $headers = ['STT', 'Mã GD', 'Số tiền', 'Ngân hàng', 'Mã VNPay', 'Hóa đơn', 'Khách hàng', 'Ngày TT'];
        $col = 'A';
        foreach ($headers as $header) {
            $sheet->setCellValue($col . $row, $header);
            $col++;
        }
        $this->applyHeaderStyle($sheet, 'A' . $row . ':H' . $row);
        $row++;

        if (empty($data['successful'])) {
            $sheet->setCellValue('A' . $row, 'Không có giao dịch thành công');
            $sheet->mergeCells('A' . $row . ':H' . $row);
            $sheet->getStyle('A' . $row)->getAlignment()->setHorizontal(\PhpOffice\PhpSpreadsheet\Style\Alignment::HORIZONTAL_CENTER);
        } else {
            $stt = 1;
            foreach ($data['successful'] as $tx) {
                $sheet->setCellValue('A' . $row, $stt);
                $sheet->setCellValue('B' . $row, (string) ($tx['txn_ref'] ?? '-'));
                $sheet->setCellValue('C' . $row, (int) ($tx['amount'] ?? 0));
                $sheet->setCellValue('D' . $row, (string) ($tx['vnp_bank_code'] ?? '-'));
                $sheet->setCellValue('E' . $row, (string) ($tx['vnp_transaction_no'] ?? '-'));
                $sheet->setCellValue('F' . $row, (string) ($tx['invoice_no'] ?? '-'));
                $sheet->setCellValue('G' . $row, (string) ($tx['tenant_name'] ?? '-'));
                $sheet->setCellValue('H' . $row, $this->formatDateTime($tx['paid_at'] ?? null));

                $stt++;
                $row++;
            }

            // Total row
            $sheet->setCellValue('B' . $row, 'TỔNG CỘNG');
            $sheet->setCellValue('C' . $row, $data['totalSuccess']);
            $sheet->getStyle('B' . $row . ':C' . $row)->getFont()->setBold(true);
        }

        // Styles
        $lastRow = $row;
        $this->applyTableStyle($sheet, 'A4:H' . $lastRow);
        $this->applyMoneyFormat($sheet, 'C5:C' . $lastRow);
        $this->setColumnWidths($sheet, [
            'A' => 6, 'B' => 20, 'C' => 15, 'D' => 12,
            'E' => 18, 'F' => 15, 'G' => 20, 'H' => 18,
        ]);
    }

    /**
     * Sheet 4: Failed/pending transactions.
     */
    private function buildFailedPendingSheet(array $data): void
    {
        $sheet = $this->addSheet('GD Lỗi-Chờ');
        $row = 1;

        // Title
        $sheet->setCellValue('A' . $row, 'GIAO DỊCH THẤT BẠI / ĐANG CHỜ');
        $this->applyTitleStyle($sheet, 'A' . $row . ':H' . $row);
        $row += 2;

        // Headers
        $headers = ['STT', 'Mã GD', 'Số tiền', 'Response', 'Lỗi', 'Trạng thái', 'Hóa đơn', 'Ngày tạo'];
        $col = 'A';
        foreach ($headers as $header) {
            $sheet->setCellValue($col . $row, $header);
            $col++;
        }
        $this->applyHeaderStyle($sheet, 'A' . $row . ':H' . $row);
        $row++;

        $allFailedPending = array_merge($data['failed'], $data['pending']);

        if (empty($allFailedPending)) {
            $sheet->setCellValue('A' . $row, 'Không có giao dịch lỗi hoặc đang chờ');
            $sheet->mergeCells('A' . $row . ':H' . $row);
            $sheet->getStyle('A' . $row)->getAlignment()->setHorizontal(\PhpOffice\PhpSpreadsheet\Style\Alignment::HORIZONTAL_CENTER);
        } else {
            $stt = 1;
            foreach ($allFailedPending as $tx) {
                $sheet->setCellValue('A' . $row, $stt);
                $sheet->setCellValue('B' . $row, (string) ($tx['txn_ref'] ?? '-'));
                $sheet->setCellValue('C' . $row, (int) ($tx['amount'] ?? 0));
                $sheet->setCellValue('D' . $row, (string) ($tx['vnp_response_code'] ?? '-'));
                $sheet->setCellValue('E' . $row, $this->getVnpayErrorMessage((string) ($tx['vnp_response_code'] ?? '')));
                $sheet->setCellValue('F' . $row, $this->translateVnpayStatus((string) ($tx['status'] ?? '')));
                $sheet->setCellValue('G' . $row, (string) ($tx['invoice_no'] ?? '-'));
                $sheet->setCellValue('H' . $row, $this->formatDateTime($tx['created_at'] ?? null));

                // Color status
                $status = (string) ($tx['status'] ?? '');
                if (in_array($status, ['failed', 'expired', 'cancelled'], true)) {
                    $sheet->getStyle('F' . $row)->getFont()->getColor()->setRGB('D63638');
                } else {
                    $sheet->getStyle('F' . $row)->getFont()->getColor()->setRGB('996800');
                }

                $stt++;
                $row++;
            }
        }

        // Styles
        $lastRow = $row - 1;
        $this->applyTableStyle($sheet, 'A3:H' . $lastRow);
        $this->applyMoneyFormat($sheet, 'C4:C' . $lastRow);
        $this->setColumnWidths($sheet, [
            'A' => 6, 'B' => 20, 'C' => 15, 'D' => 10,
            'E' => 30, 'F' => 15, 'G' => 15, 'H' => 18,
        ]);
    }

    /**
     * Translate VNPay status to Vietnamese.
     */
    private function translateVnpayStatus(string $status): string
    {
        return match ($status) {
            'pending'   => 'Chờ thanh toán',
            'paid'      => 'Thành công',
            'failed'    => 'Thất bại',
            'expired'   => 'Hết hạn',
            'cancelled' => 'Đã hủy',
            default     => ucfirst($status),
        };
    }

    /**
     * Get VNPay error message from response code.
     */
    private function getVnpayErrorMessage(string $responseCode): string
    {
        $messages = [
            '00' => 'Giao dịch thành công',
            '07' => 'Trừ tiền thành công, giao dịch bị nghi ngờ',
            '09' => 'Thẻ/Tài khoản chưa đăng ký InternetBanking',
            '10' => 'Xác thực thông tin thẻ/tài khoản không đúng quá 3 lần',
            '11' => 'Đã hết hạn chờ thanh toán',
            '12' => 'Thẻ/Tài khoản bị khóa',
            '13' => 'Nhập sai mật khẩu xác thực giao dịch (OTP)',
            '24' => 'Khách hàng hủy giao dịch',
            '51' => 'Tài khoản không đủ số dư để thực hiện giao dịch',
            '65' => 'Tài khoản đã vượt quá hạn mức giao dịch trong ngày',
            '75' => 'Ngân hàng thanh toán đang bảo trì',
            '79' => 'Nhập sai mật khẩu thanh toán quá số lần quy định',
            '99' => 'Lỗi không xác định',
        ];

        return $messages[$responseCode] ?? 'Mã lỗi: ' . $responseCode;
    }
}
