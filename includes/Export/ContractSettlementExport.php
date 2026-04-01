<?php

declare(strict_types=1);

namespace Cosiana\Export;

use Cosiana\Repositories\ContractRepository;
use Cosiana\Repositories\InvoiceRepository;
use Cosiana\Repositories\PaymentRepository;
use Cosiana\Repositories\RefundRepository;
use Cosiana\Repositories\TransferRepository;
use Cosiana\Repositories\TenantRepository;
use Cosiana\Repositories\UnitRepository;
use Cosiana\Repositories\PropertyRepository;
use Cosiana\Repositories\RoomTypeRepository;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

/**
 * Export service for contract settlement (kết toán hợp đồng).
 *
 * Generates Excel file with:
 * - Sheet 1: Overview (contract, tenant, unit info)
 * - Sheet 2: Settlement summary (deposit, rent, payments, balance)
 * - Sheet 3: Invoice details
 * - Sheet 4: Payment details
 * - Sheet 5: Refund history
 * - Sheet 6: Transfer history (if any)
 */
class ContractSettlementExport extends ExportService
{
    public function __construct(
        private readonly ContractRepository $contractRepo,
        private readonly InvoiceRepository $invoiceRepo,
        private readonly PaymentRepository $paymentRepo,
        private readonly RefundRepository $refundRepo,
        private readonly TransferRepository $transferRepo,
        private readonly TenantRepository $tenantRepo,
        private readonly UnitRepository $unitRepo,
        private readonly RoomTypeRepository $roomTypeRepo,
        private readonly PropertyRepository $propertyRepo,
    ) {
    }

    /**
     * Generate and stream Excel settlement report.
     *
     * @param int $contractId
     * @throws \RuntimeException If contract not found
     */
    public function export(int $contractId): void
    {
        $contract = $this->contractRepo->find($contractId);
        if ($contract === null) {
            throw new \RuntimeException(__('Contract not found.', 'cosiana-rental'));
        }

        // Load related data
        $tenant = $this->tenantRepo->find((int) $contract['tenant_id']);
        $unit = $this->unitRepo->find((int) $contract['unit_id']);
        $roomType = $unit ? $this->roomTypeRepo->find((int) $unit['room_type_id']) : null;
        $property = $roomType ? $this->propertyRepo->find((int) $roomType['property_id']) : null;

        $invoices = $this->invoiceRepo->findByContractId($contractId);
        $transfers = $this->transferRepo->findByContractId($contractId);
        $refunds = $this->refundRepo->findByContractId($contractId);

        // Get all payments for this contract's invoices
        $payments = [];
        foreach ($invoices as $invoice) {
            $invoicePayments = $this->paymentRepo->findByInvoiceId((int) $invoice['id']);
            foreach ($invoicePayments as $payment) {
                $payment['invoice_no'] = $invoice['invoice_no'];
                $payments[] = $payment;
            }
        }

        // Create spreadsheet
        $this->createSpreadsheet();

        // Build sheets
        $this->buildOverviewSheet($contract, $tenant, $unit, $roomType, $property);
        $this->buildSettlementSheet($contract, $invoices, $refunds);
        $this->buildInvoiceSheet($invoices);
        $this->buildPaymentSheet($payments);
        $this->buildRefundSheet($refunds);

        if (!empty($transfers)) {
            $this->buildTransferSheet($transfers);
        }

        // Remove default empty sheet
        $this->spreadsheet->removeSheetByIndex(
            $this->spreadsheet->getIndex($this->spreadsheet->getSheetByName('Worksheet') ?? $this->spreadsheet->getSheet(0))
        );

        // Set active sheet to first
        $this->spreadsheet->setActiveSheetIndex(0);

        // Generate filename and stream
        $contractNo = (string) ($contract['contract_no'] ?? 'unknown');
        $filename = $this->generateFilename('KetToan', $contractNo, 'xlsx');
        $this->streamExcel($filename);
    }

    /**
     * Sheet 1: Overview information.
     */
    private function buildOverviewSheet(
        array $contract,
        ?array $tenant,
        ?array $unit,
        ?array $roomType,
        ?array $property
    ): void {
        $sheet = $this->addSheet('Tổng quan');
        $row = 1;

        // Title
        $sheet->setCellValue('A' . $row, 'BIÊN BẢN QUYẾT TOÁN HỢP ĐỒNG THUÊ');
        $this->applyTitleStyle($sheet, 'A' . $row . ':F' . $row);
        $row += 2;

        // Contract info
        $row = $this->writeSectionHeader($sheet, $row, 'THÔNG TIN HỢP ĐỒNG', 'A', 'F');

        $this->writeLabelValue($sheet, $row, 'Số hợp đồng:', (string) ($contract['contract_no'] ?? '-'));
        $row++;
        $this->writeLabelValue($sheet, $row, 'Trạng thái:', $this->translateStatus((string) ($contract['status'] ?? ''), 'contract'));
        $row++;
        $this->writeLabelValue($sheet, $row, 'Ngày bắt đầu:', $this->formatDate($contract['start_date'] ?? null));
        $row++;
        $this->writeLabelValue($sheet, $row, 'Ngày kết thúc:', $this->formatDate($contract['end_date'] ?? null));
        $row++;
        $this->writeLabelValue($sheet, $row, 'Giá thuê:', $this->formatMoney((int) ($contract['rent_amount'] ?? 0)) . '/tháng');
        $row++;
        $this->writeLabelValue($sheet, $row, 'Ngày lập biên bản:', $this->formatDate(wp_date('Y-m-d') ?: date('Y-m-d')));
        $row += 2;

        // Tenant info
        $row = $this->writeSectionHeader($sheet, $row, 'BÊN THUÊ (TENANT)', 'A', 'F');

        $this->writeLabelValue($sheet, $row, 'Họ và tên:', (string) ($tenant['name'] ?? '-'));
        $row++;
        $this->writeLabelValue($sheet, $row, 'Số điện thoại:', (string) ($tenant['phone'] ?? '-'));
        $row++;
        $this->writeLabelValue($sheet, $row, 'Email:', (string) ($tenant['email'] ?? '-'));
        $row++;
        $this->writeLabelValue($sheet, $row, 'CCCD/CMND:', $this->maskSensitive($tenant['id_number'] ?? null));
        $row++;
        $this->writeLabelValue($sheet, $row, 'Địa chỉ:', (string) ($tenant['address'] ?? '-'));
        $row += 2;

        // Unit info
        $row = $this->writeSectionHeader($sheet, $row, 'THÔNG TIN PHÒNG', 'A', 'F');

        $this->writeLabelValue($sheet, $row, 'Mã phòng:', (string) ($unit['code'] ?? '-'));
        $row++;
        $this->writeLabelValue($sheet, $row, 'Loại phòng:', (string) ($roomType['name'] ?? '-'));
        $row++;
        $this->writeLabelValue($sheet, $row, 'Tòa nhà:', (string) ($property['name'] ?? '-'));
        $row++;
        $this->writeLabelValue($sheet, $row, 'Địa chỉ:', (string) ($property['address'] ?? '-'));

        // Auto-size
        $this->setColumnWidths($sheet, ['A' => 20, 'B' => 40, 'C' => 15, 'D' => 15, 'E' => 15, 'F' => 15]);
    }

    /**
     * Sheet 2: Settlement summary (bảng quyết toán).
     */
    private function buildSettlementSheet(array $contract, array $invoices, array $refunds): void
    {
        $sheet = $this->addSheet('Quyết toán');
        $row = 1;

        // Title
        $sheet->setCellValue('A' . $row, 'BẢNG QUYẾT TOÁN');
        $this->applyTitleStyle($sheet, 'A' . $row . ':C' . $row);
        $row += 2;

        // Calculate totals
        $depositAmount = (int) ($contract['deposit_amount'] ?? 0);
        $refundableAmount = (int) ($contract['refundable_amount'] ?? 0);

        $totalRent = 0;
        $totalAdjustment = 0;
        $totalPaid = 0;
        $totalDepositApplied = 0;
        $totalOutstanding = 0;

        foreach ($invoices as $inv) {
            $type = (string) ($inv['type'] ?? '');
            $total = (int) ($inv['total_amount'] ?? 0);
            $paid = (int) ($inv['paid_amount'] ?? 0);
            $depositApplied = (int) ($inv['deposit_applied_amount'] ?? 0);

            if ($type === 'rent') {
                $totalRent += $total;
            } elseif ($type === 'adjustment') {
                $totalAdjustment += $total;
            }

            // Don't count deposit invoice in totals
            if ($type !== 'deposit') {
                $totalPaid += $paid;
                $totalDepositApplied += $depositApplied;
                $remaining = $total - $paid - $depositApplied;
                if ($remaining > 0) {
                    $totalOutstanding += $remaining;
                }
            }
        }

        $totalRefunded = 0;
        foreach ($refunds as $refund) {
            if (($refund['status'] ?? '') === 'completed') {
                $totalRefunded += (int) ($refund['amount'] ?? 0);
            }
        }

        // Headers
        $sheet->setCellValue('A' . $row, 'Khoản mục');
        $sheet->setCellValue('B' . $row, 'Số tiền (VND)');
        $sheet->setCellValue('C' . $row, 'Ghi chú');
        $this->applyHeaderStyle($sheet, 'A' . $row . ':C' . $row);
        $row++;

        // A. Deposit
        $row = $this->writeSectionHeader($sheet, $row, 'A. TIỀN CỌC', 'A', 'C');
        $sheet->setCellValue('A' . $row, 'Tiền cọc đã nhận');
        $sheet->setCellValue('B' . $row, $depositAmount);
        $sheet->setCellValue('C' . $row, $this->translatePaymentMethod((string) ($contract['deposit_method'] ?? 'cash')));
        $row++;

        // B. Rent charges
        $row = $this->writeSectionHeader($sheet, $row, 'B. TIỀN THUÊ PHÁT SINH', 'A', 'C');
        $sheet->setCellValue('A' . $row, 'Tổng tiền thuê');
        $sheet->setCellValue('B' . $row, $totalRent);
        $row++;

        if ($totalAdjustment > 0) {
            $sheet->setCellValue('A' . $row, 'Tiền điều chỉnh (chuyển phòng)');
            $sheet->setCellValue('B' . $row, $totalAdjustment);
            $row++;
        }

        $totalCharges = $totalRent + $totalAdjustment;
        $sheet->setCellValue('A' . $row, 'Cộng phát sinh');
        $sheet->setCellValue('B' . $row, $totalCharges);
        $sheet->getStyle('A' . $row . ':B' . $row)->getFont()->setBold(true);
        $row++;

        // C. Payments
        $row = $this->writeSectionHeader($sheet, $row, 'C. ĐÃ THANH TOÁN', 'A', 'C');
        $sheet->setCellValue('A' . $row, 'Thanh toán trực tiếp');
        $sheet->setCellValue('B' . $row, $totalPaid);
        $row++;

        if ($totalDepositApplied > 0) {
            $sheet->setCellValue('A' . $row, 'Khấu trừ từ tiền cọc');
            $sheet->setCellValue('B' . $row, $totalDepositApplied);
            $row++;
        }

        $totalPayments = $totalPaid + $totalDepositApplied;
        $sheet->setCellValue('A' . $row, 'Cộng đã thanh toán');
        $sheet->setCellValue('B' . $row, $totalPayments);
        $sheet->getStyle('A' . $row . ':B' . $row)->getFont()->setBold(true);
        $row++;

        // D. Outstanding
        $row = $this->writeSectionHeader($sheet, $row, 'D. CÔNG NỢ CÒN LẠI (B - C)', 'A', 'C');
        $sheet->setCellValue('A' . $row, 'Công nợ còn lại');
        $sheet->setCellValue('B' . $row, $totalOutstanding);
        $sheet->getStyle('A' . $row . ':B' . $row)->getFont()->setBold(true);
        if ($totalOutstanding > 0) {
            $sheet->getStyle('B' . $row)->getFont()->getColor()->setRGB('D63638');
        }
        $row++;

        // E. Deposit after deduction
        $row = $this->writeSectionHeader($sheet, $row, 'E. TIỀN CỌC SAU KHẤU TRỪ', 'A', 'C');
        $depositAfterDeduction = $depositAmount - $totalDepositApplied;
        $sheet->setCellValue('A' . $row, 'Tiền cọc sau khấu trừ');
        $sheet->setCellValue('B' . $row, $depositAfterDeduction);
        $row++;

        $sheet->setCellValue('A' . $row, 'Đã hoàn trả');
        $sheet->setCellValue('B' . $row, $totalRefunded);
        $row++;

        $sheet->setCellValue('A' . $row, 'Còn lại chưa hoàn');
        $sheet->setCellValue('B' . $row, $refundableAmount);
        $sheet->getStyle('A' . $row . ':B' . $row)->getFont()->setBold(true);
        $row++;

        // F. Final settlement
        $row = $this->writeSectionHeader($sheet, $row, 'F. KẾT LUẬN', 'A', 'C');

        if ($totalOutstanding > 0) {
            $sheet->setCellValue('A' . $row, 'Tenant còn nợ');
            $sheet->setCellValue('B' . $row, $totalOutstanding);
            $sheet->getStyle('B' . $row)->getFont()->getColor()->setRGB('D63638');
        } elseif ($refundableAmount > 0) {
            $sheet->setCellValue('A' . $row, 'Cần hoàn trả cho Tenant');
            $sheet->setCellValue('B' . $row, $refundableAmount);
            $sheet->getStyle('B' . $row)->getFont()->getColor()->setRGB('00A32A');
        } else {
            $sheet->setCellValue('A' . $row, 'Đã quyết toán xong');
            $sheet->setCellValue('B' . $row, 0);
        }
        $sheet->getStyle('A' . $row . ':B' . $row)->getFont()->setBold(true);

        // Format money column
        $this->applyMoneyFormat($sheet, 'B4:B' . $row);

        // Widths
        $this->setColumnWidths($sheet, ['A' => 35, 'B' => 20, 'C' => 25]);

        // Apply table borders
        $this->applyTableStyle($sheet, 'A3:C' . $row);
    }

    /**
     * Sheet 3: Invoice details.
     */
    private function buildInvoiceSheet(array $invoices): void
    {
        $sheet = $this->addSheet('Chi tiết hóa đơn');
        $row = 1;

        // Title
        $sheet->setCellValue('A' . $row, 'CHI TIẾT HÓA ĐƠN');
        $this->applyTitleStyle($sheet, 'A' . $row . ':I' . $row);
        $row += 2;

        // Headers
        $headers = ['STT', 'Số HĐ', 'Loại', 'Kỳ thanh toán', 'Hạn TT', 'Tổng tiền', 'Đã TT', 'Cọc khấu trừ', 'Trạng thái'];
        $col = 'A';
        foreach ($headers as $header) {
            $sheet->setCellValue($col . $row, $header);
            $col++;
        }
        $this->applyHeaderStyle($sheet, 'A' . $row . ':I' . $row);
        $row++;

        // Data rows
        $stt = 1;
        foreach ($invoices as $inv) {
            $period = '-';
            if (!empty($inv['period_start']) && !empty($inv['period_end'])) {
                $period = $this->formatDate($inv['period_start']) . ' - ' . $this->formatDate($inv['period_end']);
            }

            $sheet->setCellValue('A' . $row, $stt);
            $sheet->setCellValue('B' . $row, (string) ($inv['invoice_no'] ?? '-'));
            $sheet->setCellValue('C' . $row, $this->translateInvoiceType((string) ($inv['type'] ?? '')));
            $sheet->setCellValue('D' . $row, $period);
            $sheet->setCellValue('E' . $row, $this->formatDate($inv['due_date'] ?? null));
            $sheet->setCellValue('F' . $row, (int) ($inv['total_amount'] ?? 0));
            $sheet->setCellValue('G' . $row, (int) ($inv['paid_amount'] ?? 0));
            $sheet->setCellValue('H' . $row, (int) ($inv['deposit_applied_amount'] ?? 0));
            $sheet->setCellValue('I' . $row, $this->translateStatus((string) ($inv['status'] ?? ''), 'invoice'));

            $stt++;
            $row++;
        }

        // Apply styles
        $lastDataRow = $row - 1;
        $this->applyTableStyle($sheet, 'A3:I' . $lastDataRow);
        $this->applyMoneyFormat($sheet, 'F4:H' . $lastDataRow);

        // Column widths
        $this->setColumnWidths($sheet, [
            'A' => 6,
            'B' => 15,
            'C' => 12,
            'D' => 25,
            'E' => 12,
            'F' => 15,
            'G' => 15,
            'H' => 15,
            'I' => 18,
        ]);
    }

    /**
     * Sheet 4: Payment details.
     */
    private function buildPaymentSheet(array $payments): void
    {
        $sheet = $this->addSheet('Chi tiết thanh toán');
        $row = 1;

        // Title
        $sheet->setCellValue('A' . $row, 'CHI TIẾT THANH TOÁN');
        $this->applyTitleStyle($sheet, 'A' . $row . ':G' . $row);
        $row += 2;

        // Headers
        $headers = ['STT', 'Ngày TT', 'Hóa đơn', 'Số tiền', 'Phương thức', 'Mã giao dịch', 'Trạng thái'];
        $col = 'A';
        foreach ($headers as $header) {
            $sheet->setCellValue($col . $row, $header);
            $col++;
        }
        $this->applyHeaderStyle($sheet, 'A' . $row . ':G' . $row);
        $row++;

        if (empty($payments)) {
            $sheet->setCellValue('A' . $row, 'Không có thanh toán nào');
            $sheet->mergeCells('A' . $row . ':G' . $row);
            $sheet->getStyle('A' . $row)->getAlignment()->setHorizontal(\PhpOffice\PhpSpreadsheet\Style\Alignment::HORIZONTAL_CENTER);
            $row++;
        } else {
            $stt = 1;
            foreach ($payments as $pay) {
                $sheet->setCellValue('A' . $row, $stt);
                $sheet->setCellValue('B' . $row, $this->formatDateTime($pay['paid_at'] ?? $pay['created_at'] ?? null));
                $sheet->setCellValue('C' . $row, (string) ($pay['invoice_no'] ?? '-'));
                $sheet->setCellValue('D' . $row, (int) ($pay['amount'] ?? 0));
                $sheet->setCellValue('E' . $row, $this->translatePaymentMethod((string) ($pay['method'] ?? '')));
                $sheet->setCellValue('F' . $row, (string) ($pay['transaction_ref'] ?? '-'));
                $sheet->setCellValue('G' . $row, $this->translateStatus((string) ($pay['status'] ?? ''), 'payment'));

                $stt++;
                $row++;
            }
        }

        // Apply styles
        $lastDataRow = $row - 1;
        $this->applyTableStyle($sheet, 'A3:G' . $lastDataRow);
        if (!empty($payments)) {
            $this->applyMoneyFormat($sheet, 'D4:D' . $lastDataRow);
        }

        // Column widths
        $this->setColumnWidths($sheet, [
            'A' => 6,
            'B' => 18,
            'C' => 15,
            'D' => 15,
            'E' => 15,
            'F' => 20,
            'G' => 15,
        ]);
    }

    /**
     * Sheet 5: Refund history.
     */
    private function buildRefundSheet(array $refunds): void
    {
        $sheet = $this->addSheet('Hoàn cọc');
        $row = 1;

        // Title
        $sheet->setCellValue('A' . $row, 'LỊCH SỬ HOÀN CỌC');
        $this->applyTitleStyle($sheet, 'A' . $row . ':F' . $row);
        $row += 2;

        // Headers
        $headers = ['STT', 'Ngày', 'Số tiền', 'Phương thức', 'Lý do', 'Trạng thái'];
        $col = 'A';
        foreach ($headers as $header) {
            $sheet->setCellValue($col . $row, $header);
            $col++;
        }
        $this->applyHeaderStyle($sheet, 'A' . $row . ':F' . $row);
        $row++;

        if (empty($refunds)) {
            $sheet->setCellValue('A' . $row, 'Chưa có hoàn cọc nào');
            $sheet->mergeCells('A' . $row . ':F' . $row);
            $sheet->getStyle('A' . $row)->getAlignment()->setHorizontal(\PhpOffice\PhpSpreadsheet\Style\Alignment::HORIZONTAL_CENTER);
            $row++;
        } else {
            $stt = 1;
            foreach ($refunds as $refund) {
                $sheet->setCellValue('A' . $row, $stt);
                $sheet->setCellValue('B' . $row, $this->formatDateTime($refund['processed_at'] ?? $refund['created_at'] ?? null));
                $sheet->setCellValue('C' . $row, (int) ($refund['amount'] ?? 0));
                $sheet->setCellValue('D' . $row, $this->translatePaymentMethod((string) ($refund['method'] ?? '')));
                $sheet->setCellValue('E' . $row, (string) ($refund['reason'] ?? '-'));
                $sheet->setCellValue('F' . $row, $this->translateStatus((string) ($refund['status'] ?? ''), 'refund'));

                $stt++;
                $row++;
            }
        }

        // Apply styles
        $lastDataRow = $row - 1;
        $this->applyTableStyle($sheet, 'A3:F' . $lastDataRow);
        if (!empty($refunds)) {
            $this->applyMoneyFormat($sheet, 'C4:C' . $lastDataRow);
        }

        // Column widths
        $this->setColumnWidths($sheet, [
            'A' => 6,
            'B' => 18,
            'C' => 15,
            'D' => 15,
            'E' => 30,
            'F' => 15,
        ]);
    }

    /**
     * Sheet 6: Transfer history (optional).
     */
    private function buildTransferSheet(array $transfers): void
    {
        $sheet = $this->addSheet('Chuyển phòng');
        $row = 1;

        // Title
        $sheet->setCellValue('A' . $row, 'LỊCH SỬ CHUYỂN PHÒNG');
        $this->applyTitleStyle($sheet, 'A' . $row . ':G' . $row);
        $row += 2;

        // Headers
        $headers = ['STT', 'Ngày', 'Từ phòng', 'Đến phòng', 'Giá cũ', 'Giá mới', 'Chênh lệch'];
        $col = 'A';
        foreach ($headers as $header) {
            $sheet->setCellValue($col . $row, $header);
            $col++;
        }
        $this->applyHeaderStyle($sheet, 'A' . $row . ':G' . $row);
        $row++;

        $stt = 1;
        foreach ($transfers as $transfer) {
            $oldRent = (int) ($transfer['old_rent'] ?? 0);
            $newRent = (int) ($transfer['new_rent'] ?? 0);
            $diff = $newRent - $oldRent;

            // Get unit codes
            $fromUnit = $this->unitRepo->find((int) ($transfer['from_unit_id'] ?? 0));
            $toUnit = $this->unitRepo->find((int) ($transfer['to_unit_id'] ?? 0));

            $sheet->setCellValue('A' . $row, $stt);
            $sheet->setCellValue('B' . $row, $this->formatDate($transfer['effective_date'] ?? null));
            $sheet->setCellValue('C' . $row, (string) ($fromUnit['code'] ?? '-'));
            $sheet->setCellValue('D' . $row, (string) ($toUnit['code'] ?? '-'));
            $sheet->setCellValue('E' . $row, $oldRent);
            $sheet->setCellValue('F' . $row, $newRent);
            $sheet->setCellValue('G' . $row, $diff);

            // Color the diff
            if ($diff > 0) {
                $sheet->getStyle('G' . $row)->getFont()->getColor()->setRGB('D63638');
            } elseif ($diff < 0) {
                $sheet->getStyle('G' . $row)->getFont()->getColor()->setRGB('00A32A');
            }

            $stt++;
            $row++;
        }

        // Apply styles
        $lastDataRow = $row - 1;
        $this->applyTableStyle($sheet, 'A3:G' . $lastDataRow);
        $this->applyMoneyFormat($sheet, 'E4:G' . $lastDataRow);

        // Column widths
        $this->setColumnWidths($sheet, [
            'A' => 6,
            'B' => 12,
            'C' => 12,
            'D' => 12,
            'E' => 15,
            'F' => 15,
            'G' => 15,
        ]);
    }
}
