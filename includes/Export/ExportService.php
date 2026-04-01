<?php

declare(strict_types=1);

namespace Cosiana\Export;

use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Style\NumberFormat;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

/**
 * Base service for export functionality with common Excel/PDF utilities.
 */
abstract class ExportService
{
    protected Spreadsheet $spreadsheet;

    /**
     * Format money in VND (Vietnamese style: 1.000.000).
     */
    protected function formatMoney(int $amount): string
    {
        return number_format($amount, 0, ',', '.') . ' VND';
    }

    /**
     * Format date in Vietnamese style (dd/mm/yyyy).
     */
    protected function formatDate(?string $date): string
    {
        if (empty($date)) {
            return '-';
        }
        return wp_date('d/m/Y', strtotime($date)) ?: $date;
    }

    /**
     * Format datetime in Vietnamese style (dd/mm/yyyy HH:mm).
     */
    protected function formatDateTime(?string $datetime): string
    {
        if (empty($datetime)) {
            return '-';
        }
        return wp_date('d/m/Y H:i', strtotime($datetime)) ?: $datetime;
    }

    /**
     * Translate status to Vietnamese.
     *
     * @param string $status
     * @param string $type Entity type (contract, invoice, payment, refund)
     */
    protected function translateStatus(string $status, string $type = 'invoice'): string
    {
        $translations = [
            'contract' => [
                'booking'    => 'Đang đặt cọc',
                'active'     => 'Đang thuê',
                'terminated' => 'Đã kết thúc',
                'expired'    => 'Hết hạn',
            ],
            'invoice' => [
                'pending' => 'Chưa thanh toán',
                'partial' => 'Thanh toán một phần',
                'paid'    => 'Đã thanh toán',
                'overdue' => 'Quá hạn',
                'voided'  => 'Đã hủy',
            ],
            'payment' => [
                'pending'  => 'Chờ xác nhận',
                'verified' => 'Đã xác nhận',
                'rejected' => 'Từ chối',
            ],
            'refund' => [
                'pending'    => 'Chờ xử lý',
                'processing' => 'Đang xử lý',
                'completed'  => 'Hoàn thành',
                'failed'     => 'Thất bại',
            ],
        ];

        return $translations[$type][$status] ?? ucfirst($status);
    }

    /**
     * Translate invoice type to Vietnamese.
     */
    protected function translateInvoiceType(string $type): string
    {
        return match ($type) {
            'deposit'    => 'Tiền cọc',
            'rent'       => 'Tiền thuê',
            'adjustment' => 'Điều chỉnh',
            default      => ucfirst($type),
        };
    }

    /**
     * Translate payment method to Vietnamese.
     */
    protected function translatePaymentMethod(string $method): string
    {
        return match ($method) {
            'cash'          => 'Tiền mặt',
            'bank_transfer' => 'Chuyển khoản',
            'vnpay'         => 'VNPay',
            default         => ucfirst($method),
        };
    }

    /**
     * Create a new spreadsheet.
     */
    protected function createSpreadsheet(): Spreadsheet
    {
        $this->spreadsheet = new Spreadsheet();
        return $this->spreadsheet;
    }

    /**
     * Add a new worksheet.
     */
    protected function addSheet(string $title): Worksheet
    {
        $sheet = $this->spreadsheet->createSheet();
        $sheet->setTitle($this->sanitizeSheetTitle($title));
        return $sheet;
    }

    /**
     * Sanitize sheet title (max 31 chars, no special chars).
     */
    protected function sanitizeSheetTitle(string $title): string
    {
        // Remove invalid characters
        $title = preg_replace('/[\\\\\\/*?:\\[\\]]/', '', $title) ?? $title;
        // Limit to 31 characters
        return mb_substr($title, 0, 31);
    }

    /**
     * Apply header style to a row.
     *
     * @param Worksheet $sheet
     * @param string $range Cell range (e.g., "A1:H1")
     */
    protected function applyHeaderStyle(Worksheet $sheet, string $range): void
    {
        $sheet->getStyle($range)->applyFromArray([
            'font' => [
                'bold' => true,
                'color' => ['rgb' => 'FFFFFF'],
            ],
            'fill' => [
                'fillType' => Fill::FILL_SOLID,
                'startColor' => ['rgb' => '2271B1'],
            ],
            'alignment' => [
                'horizontal' => Alignment::HORIZONTAL_CENTER,
                'vertical' => Alignment::VERTICAL_CENTER,
            ],
            'borders' => [
                'allBorders' => [
                    'borderStyle' => Border::BORDER_THIN,
                    'color' => ['rgb' => '000000'],
                ],
            ],
        ]);
    }

    /**
     * Apply title style (large, centered, merged).
     *
     * @param Worksheet $sheet
     * @param string $range Cell range to merge
     */
    protected function applyTitleStyle(Worksheet $sheet, string $range): void
    {
        $sheet->mergeCells($range);
        $sheet->getStyle($range)->applyFromArray([
            'font' => [
                'bold' => true,
                'size' => 16,
                'color' => ['rgb' => '1A5D99'],
            ],
            'alignment' => [
                'horizontal' => Alignment::HORIZONTAL_CENTER,
                'vertical' => Alignment::VERTICAL_CENTER,
            ],
        ]);
    }

    /**
     * Apply table body style.
     *
     * @param Worksheet $sheet
     * @param string $range Cell range
     */
    protected function applyTableStyle(Worksheet $sheet, string $range): void
    {
        $sheet->getStyle($range)->applyFromArray([
            'borders' => [
                'allBorders' => [
                    'borderStyle' => Border::BORDER_THIN,
                    'color' => ['rgb' => 'CCCCCC'],
                ],
            ],
            'alignment' => [
                'vertical' => Alignment::VERTICAL_CENTER,
            ],
        ]);
    }

    /**
     * Apply money format to a column or range.
     *
     * @param Worksheet $sheet
     * @param string $range
     */
    protected function applyMoneyFormat(Worksheet $sheet, string $range): void
    {
        $sheet->getStyle($range)->getNumberFormat()
            ->setFormatCode('#,##0" VND"');
        $sheet->getStyle($range)->getAlignment()
            ->setHorizontal(Alignment::HORIZONTAL_RIGHT);
    }

    /**
     * Auto-size columns.
     *
     * @param Worksheet $sheet
     * @param string $startCol
     * @param string $endCol
     */
    protected function autoSizeColumns(Worksheet $sheet, string $startCol, string $endCol): void
    {
        $start = ord($startCol);
        $end = ord($endCol);

        for ($i = $start; $i <= $end; $i++) {
            $sheet->getColumnDimension(chr($i))->setAutoSize(true);
        }
    }

    /**
     * Set column widths manually.
     *
     * @param Worksheet $sheet
     * @param array<string, int|float> $widths Column => width mapping
     */
    protected function setColumnWidths(Worksheet $sheet, array $widths): void
    {
        foreach ($widths as $col => $width) {
            $sheet->getColumnDimension($col)->setWidth($width);
        }
    }

    /**
     * Write data rows to sheet starting from a row.
     *
     * @param Worksheet $sheet
     * @param array<int, array<int|string, mixed>> $data
     * @param int $startRow
     * @return int Next available row
     */
    protected function writeDataRows(Worksheet $sheet, array $data, int $startRow): int
    {
        $row = $startRow;
        foreach ($data as $rowData) {
            $col = 'A';
            foreach ($rowData as $value) {
                $sheet->setCellValue($col . $row, $value);
                $col++;
            }
            $row++;
        }
        return $row;
    }

    /**
     * Write a label-value pair row.
     *
     * @param Worksheet $sheet
     * @param int $row
     * @param string $label
     * @param string|int|float $value
     * @param string $labelCol
     * @param string $valueCol
     */
    protected function writeLabelValue(
        Worksheet $sheet,
        int $row,
        string $label,
        string|int|float $value,
        string $labelCol = 'A',
        string $valueCol = 'B'
    ): void {
        $sheet->setCellValue($labelCol . $row, $label);
        $sheet->setCellValue($valueCol . $row, $value);
        $sheet->getStyle($labelCol . $row)->getFont()->setBold(true);
    }

    /**
     * Stream Excel file to browser for download.
     *
     * @param string $filename
     */
    protected function streamExcel(string $filename): void
    {
        // Sanitize filename
        $filename = preg_replace('/[^a-zA-Z0-9_\-\.]/', '_', $filename) ?? $filename;

        // Set headers
        header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        header('Content-Disposition: attachment;filename="' . $filename . '"');
        header('Cache-Control: max-age=0');
        header('Cache-Control: max-age=1');
        header('Expires: Mon, 26 Jul 1997 05:00:00 GMT');
        header('Last-Modified: ' . gmdate('D, d M Y H:i:s') . ' GMT');
        header('Cache-Control: cache, must-revalidate');
        header('Pragma: public');

        $writer = new Xlsx($this->spreadsheet);
        $writer->save('php://output');

        // Clean up
        $this->spreadsheet->disconnectWorksheets();
        unset($this->spreadsheet);

        exit;
    }

    /**
     * Generate safe filename with timestamp.
     *
     * @param string $prefix
     * @param string $identifier
     * @param string $extension
     */
    protected function generateFilename(string $prefix, string $identifier, string $extension = 'xlsx'): string
    {
        $identifier = preg_replace('/[^a-zA-Z0-9_\-]/', '_', $identifier) ?? $identifier;
        $date = wp_date('Ymd_His') ?: date('Ymd_His');
        return "{$prefix}_{$identifier}_{$date}.{$extension}";
    }

    /**
     * Mask sensitive data (e.g., ID number: 123456789 -> ****6789).
     */
    protected function maskSensitive(?string $value, int $visibleChars = 4): string
    {
        if (empty($value)) {
            return '-';
        }

        $length = mb_strlen($value);
        if ($length <= $visibleChars) {
            return str_repeat('*', $length);
        }

        $masked = str_repeat('*', $length - $visibleChars);
        return $masked . mb_substr($value, -$visibleChars);
    }

    /**
     * Create section header row (merged, colored background).
     *
     * @param Worksheet $sheet
     * @param int $row
     * @param string $title
     * @param string $startCol
     * @param string $endCol
     * @return int Next row
     */
    protected function writeSectionHeader(
        Worksheet $sheet,
        int $row,
        string $title,
        string $startCol = 'A',
        string $endCol = 'F'
    ): int {
        $range = "{$startCol}{$row}:{$endCol}{$row}";
        $sheet->mergeCells($range);
        $sheet->setCellValue("{$startCol}{$row}", $title);

        $sheet->getStyle($range)->applyFromArray([
            'font' => [
                'bold' => true,
                'color' => ['rgb' => '1A5D99'],
            ],
            'fill' => [
                'fillType' => Fill::FILL_SOLID,
                'startColor' => ['rgb' => 'E8F4FD'],
            ],
            'alignment' => [
                'horizontal' => Alignment::HORIZONTAL_LEFT,
                'vertical' => Alignment::VERTICAL_CENTER,
            ],
        ]);

        $sheet->getRowDimension($row)->setRowHeight(25);

        return $row + 1;
    }
}
