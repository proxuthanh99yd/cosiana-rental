<?php

declare(strict_types=1);

namespace Cosiana\Admin\ListTables;

class InvoiceListTable extends AbstractListTable
{
    protected function getSlug(): string
    {
        return 'cosiana-rental-invoices';
    }

    protected function getSingular(): string
    {
        return 'invoice';
    }

    protected function getPlural(): string
    {
        return 'invoices';
    }

    /**
     * @return array<string, string>
     */
    protected function getColumns(): array
    {
        return [
            'invoice_no'             => __('Invoice No', 'cosiana-rental'),
            'type'                   => __('Type', 'cosiana-rental'),
            'contract_no'            => __('Contract', 'cosiana-rental'),
            'total_amount'           => __('Total Amount', 'cosiana-rental'),
            'paid_amount'            => __('Paid', 'cosiana-rental'),
            'deposit_applied_amount' => __('Deposit Applied', 'cosiana-rental'),
            'due_date'               => __('Due Date', 'cosiana-rental'),
            'status'                 => __('Status', 'cosiana-rental'),
            'actions'                => __('Actions', 'cosiana-rental'),
        ];
    }

    /**
     * @return array<string, array{0: string, 1: bool}>
     */
    protected function getSortableColumns(): array
    {
        return [
            'invoice_no'   => ['invoice_no', false],
            'total_amount' => ['total_amount', false],
            'due_date'     => ['due_date', false],
            'created_at'   => ['created_at', true],
        ];
    }

    /**
     * Search is handled via JOIN in the repository paginate method,
     * so return empty here to avoid AbstractListTable adding WHERE clauses
     * on columns that don't exist on the base table.
     *
     * @return string[]
     */
    protected function getSearchColumns(): array
    {
        return [];
    }

    /**
     * Status filter tabs.
     *
     * @return array<string, string>
     */
    protected function get_views(): array
    {
        $currentStatus = isset($_GET['status']) ? sanitize_text_field($_GET['status']) : '';

        $views = [];

        $views['all'] = sprintf(
            '<a href="%s"%s>%s</a>',
            esc_url(admin_url('admin.php?page=' . $this->getSlug())),
            $currentStatus === '' ? ' class="current"' : '',
            __('All', 'cosiana-rental'),
        );

        foreach (['pending', 'partial', 'paid', 'overdue', 'voided'] as $status) {
            $count = $this->repository->count(['status' => $status]);
            $views[$status] = sprintf(
                '<a href="%s"%s>%s <span class="count">(%d)</span></a>',
                esc_url(admin_url('admin.php?page=' . $this->getSlug() . '&status=' . $status)),
                $currentStatus === $status ? ' class="current"' : '',
                ucfirst($status),
                $count,
            );
        }

        return $views;
    }

    /**
     * Render the "invoice_no" column with row actions.
     *
     * @param array<string, mixed> $item
     */
    public function column_invoice_no(array $item): string
    {
        $id = (int) $item['id'];
        $invoiceNo = esc_html((string) ($item['invoice_no'] ?? ''));
        $paidAmount = (int) ($item['paid_amount'] ?? 0);
        $status = (string) ($item['status'] ?? '');

        $editUrl = $this->getEditUrl($id);

        $actions = [
            'edit' => sprintf(
                '<a href="%s">%s</a>',
                esc_url($editUrl),
                esc_html__('Edit', 'cosiana-rental'),
            ),
        ];

        // Quick Pay action for invoices that can still receive payments
        if (in_array($status, ['pending', 'partial'], true)) {
            $totalAmount = (int) ($item['total_amount'] ?? 0);
            $depositApplied = (int) ($item['deposit_applied_amount'] ?? 0);
            $remaining = $totalAmount - $paidAmount - $depositApplied;

            if ($remaining > 0) {
                $actions['quick_pay'] = sprintf(
                    '<a href="#" class="cosiana-quick-pay-link" data-invoice-id="%d" data-invoice-no="%s">%s</a>',
                    $id,
                    esc_attr($invoiceNo),
                    esc_html__('Quick Pay', 'cosiana-rental'),
                );
            }
        }

        // Only allow delete if no payments have been received
        if ($paidAmount === 0) {
            $deleteUrl = $this->getDeleteUrl($id);
            $actions['delete'] = sprintf(
                '<a href="%s" class="submitdelete cosiana-delete-link">%s</a>',
                esc_url($deleteUrl),
                esc_html__('Delete', 'cosiana-rental'),
            );
        }

        return sprintf(
            '<strong><a href="%s">%s</a></strong>%s',
            esc_url($editUrl),
            $invoiceNo,
            $this->row_actions($actions),
        );
    }

    /**
     * Render the "contract_no" column.
     *
     * @param array<string, mixed> $item
     */
    public function column_contract_no(array $item): string
    {
        return esc_html((string) ($item['contract_no'] ?? '—'));
    }

    /**
     * Render the "type" column with a label.
     *
     * @param array<string, mixed> $item
     */
    public function column_type(array $item): string
    {
        $type = (string) ($item['type'] ?? 'rent');
        $labels = [
            'deposit'    => __('Deposit', 'cosiana-rental'),
            'rent'       => __('Rent', 'cosiana-rental'),
            'adjustment' => __('Adjustment', 'cosiana-rental'),
        ];

        return esc_html($labels[$type] ?? ucfirst($type));
    }

    /**
     * Render the "total_amount" column formatted with VND.
     *
     * @param array<string, mixed> $item
     */
    public function column_total_amount(array $item): string
    {
        $amount = (int) ($item['total_amount'] ?? 0);

        return esc_html(number_format($amount) . ' VND');
    }

    /**
     * Render the "paid_amount" column formatted with VND.
     *
     * @param array<string, mixed> $item
     */
    public function column_paid_amount(array $item): string
    {
        $amount = (int) ($item['paid_amount'] ?? 0);

        return esc_html(number_format($amount) . ' VND');
    }

    /**
     * Render the "deposit_applied_amount" column formatted with VND.
     *
     * @param array<string, mixed> $item
     */
    public function column_deposit_applied_amount(array $item): string
    {
        $amount = (int) ($item['deposit_applied_amount'] ?? 0);

        if ($amount === 0) {
            return '&mdash;';
        }

        return esc_html(number_format($amount) . ' VND');
    }

    /**
     * Render the "due_date" column. Highlight red if overdue.
     *
     * @param array<string, mixed> $item
     */
    public function column_due_date(array $item): string
    {
        if (empty($item['due_date'])) {
            return '&mdash;';
        }

        $dueDate = $item['due_date'];
        $formatted = esc_html(wp_date('Y-m-d', strtotime($dueDate)));
        $status = (string) ($item['status'] ?? '');

        // Highlight red if the invoice is overdue or past due with pending/partial status
        $isOverdue = $status === 'overdue'
            || (in_array($status, ['pending', 'partial'], true) && strtotime($dueDate) < time());

        if ($isOverdue) {
            return sprintf(
                '<span style="color:#d63638;font-weight:600;">%s</span>',
                $formatted,
            );
        }

        return $formatted;
    }

    /**
     * Render the "status" column with a colored badge.
     *
     * @param array<string, mixed> $item
     */
    public function column_status(array $item): string
    {
        $status = (string) ($item['status'] ?? '');

        ob_start();
        include COSIANA_RENTAL_DIR . 'templates/components/status-badge.php';
        return (string) ob_get_clean();
    }

    /**
     * Render the "actions" column with Quick Pay button.
     *
     * @param array<string, mixed> $item
     */
    public function column_actions(array $item): string
    {
        $status = (string) ($item['status'] ?? '');

        if (!in_array($status, ['pending', 'partial'], true)) {
            return '&mdash;';
        }

        $id = (int) $item['id'];
        $invoiceNo = (string) ($item['invoice_no'] ?? '');
        $totalAmount = (int) ($item['total_amount'] ?? 0);
        $paidAmount = (int) ($item['paid_amount'] ?? 0);
        $depositApplied = (int) ($item['deposit_applied_amount'] ?? 0);
        $remaining = $totalAmount - $paidAmount - $depositApplied;

        if ($remaining <= 0) {
            return '&mdash;';
        }

        return sprintf(
            '<a href="#" class="button button-small cosiana-quick-pay-link" data-invoice-id="%d" data-invoice-no="%s">%s</a>',
            $id,
            esc_attr($invoiceNo),
            esc_html__('Quick Pay', 'cosiana-rental'),
        );
    }
}
