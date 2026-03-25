<?php

declare(strict_types=1);

namespace Cosiana\Admin\ListTables;

class PaymentListTable extends AbstractListTable
{
    protected function getSlug(): string
    {
        return 'cosiana-rental-payments';
    }

    protected function getSingular(): string
    {
        return 'payment';
    }

    protected function getPlural(): string
    {
        return 'payments';
    }

    /**
     * @return array<string, string>
     */
    protected function getColumns(): array
    {
        return [
            'invoice_no'      => __('Invoice No', 'cosiana-rental'),
            'amount'          => __('Amount', 'cosiana-rental'),
            'method'          => __('Method', 'cosiana-rental'),
            'transaction_ref' => __('Transaction Ref', 'cosiana-rental'),
            'status'          => __('Status', 'cosiana-rental'),
            'created_at'      => __('Created', 'cosiana-rental'),
        ];
    }

    /**
     * @return array<string, array{0: string, 1: bool}>
     */
    protected function getSortableColumns(): array
    {
        return [
            'amount'     => ['amount', false],
            'created_at' => ['created_at', true],
        ];
    }

    /**
     * Search is handled via JOIN in the repository paginate method.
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

        foreach (['pending', 'verified', 'rejected'] as $status) {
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
     * Row actions available per status:
     *   - edit:   always
     *   - verify: only if status === 'pending'
     *   - reject: only if status === 'pending'
     *   - delete: only if status === 'pending'
     *
     * @param array<string, mixed> $item
     */
    public function column_invoice_no(array $item): string
    {
        $id      = (int) $item['id'];
        $status  = (string) ($item['status'] ?? '');
        $invoiceNo = esc_html((string) ($item['invoice_no'] ?? '—'));

        $editUrl = $this->getEditUrl($id);

        $actions = [
            'edit' => sprintf(
                '<a href="%s">%s</a>',
                esc_url($editUrl),
                esc_html__('Edit', 'cosiana-rental'),
            ),
        ];

        if ($status === 'pending') {
            $verifyUrl = wp_nonce_url(
                admin_url('admin.php?page=' . $this->getSlug() . '&action=verify&id=' . $id),
                'verify_payment_' . $id,
            );
            $actions['verify'] = sprintf(
                '<a href="%s">%s</a>',
                esc_url($verifyUrl),
                esc_html__('Verify', 'cosiana-rental'),
            );

            $rejectUrl = wp_nonce_url(
                admin_url('admin.php?page=' . $this->getSlug() . '&action=reject&id=' . $id),
                'reject_payment_' . $id,
            );
            $actions['reject'] = sprintf(
                '<a href="%s">%s</a>',
                esc_url($rejectUrl),
                esc_html__('Reject', 'cosiana-rental'),
            );

            $deleteUrl = $this->getDeleteUrl($id);
            $actions['delete'] = sprintf(
                '<a href="%s" class="submitdelete" onclick="return confirm(\'%s\');">%s</a>',
                esc_url($deleteUrl),
                esc_js(__('Are you sure you want to delete this payment?', 'cosiana-rental')),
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
     * Render the "amount" column formatted with VND.
     *
     * @param array<string, mixed> $item
     */
    public function column_amount(array $item): string
    {
        $amount = (int) ($item['amount'] ?? 0);

        return esc_html(number_format($amount) . ' VND');
    }

    /**
     * Render the "method" column with a human-readable label.
     *
     * @param array<string, mixed> $item
     */
    public function column_method(array $item): string
    {
        $method = (string) ($item['method'] ?? '');

        return esc_html(ucwords(str_replace('_', ' ', $method)));
    }

    /**
     * Render the "transaction_ref" column.
     *
     * @param array<string, mixed> $item
     */
    public function column_transaction_ref(array $item): string
    {
        $ref = (string) ($item['transaction_ref'] ?? '');

        return $ref !== '' ? esc_html($ref) : '&mdash;';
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
     * Render the "created_at" column.
     *
     * @param array<string, mixed> $item
     */
    public function column_created_at(array $item): string
    {
        if (empty($item['created_at'])) {
            return '&mdash;';
        }

        return esc_html(wp_date('Y-m-d H:i', strtotime($item['created_at'])));
    }
}
