<?php

declare(strict_types=1);

namespace Cosiana\Admin\ListTables;

class ContractListTable extends AbstractListTable
{
    protected function getSlug(): string
    {
        return 'cosiana-rental-contracts';
    }

    protected function getSingular(): string
    {
        return 'contract';
    }

    protected function getPlural(): string
    {
        return 'contracts';
    }

    /**
     * @return array<string, string>
     */
    protected function getColumns(): array
    {
        return [
            'contract_no'    => __('Contract No', 'cosiana-rental'),
            'unit_code'      => __('Unit', 'cosiana-rental'),
            'tenant_name'    => __('Tenant', 'cosiana-rental'),
            'rent_amount'    => __('Rent', 'cosiana-rental'),
            'deposit_amount' => __('Deposit', 'cosiana-rental'),
            'start_date'     => __('Start Date', 'cosiana-rental'),
            'end_date'       => __('End Date', 'cosiana-rental'),
            'status'         => __('Status', 'cosiana-rental'),
            'created_at'     => __('Created', 'cosiana-rental'),
        ];
    }

    /**
     * @return array<string, array{0: string, 1: bool}>
     */
    protected function getSortableColumns(): array
    {
        return [
            'contract_no' => ['contract_no', false],
            'rent_amount' => ['rent_amount', false],
            'start_date'  => ['start_date', false],
            'created_at'  => ['created_at', true],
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

        foreach (['active', 'terminated', 'expired'] as $status) {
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
     * Render the "contract_no" column with row actions.
     *
     * @param array<string, mixed> $item
     */
    public function column_contract_no(array $item): string
    {
        $id = (int) $item['id'];
        $contractNo = esc_html((string) ($item['contract_no'] ?? ''));
        $status = (string) ($item['status'] ?? '');

        $editUrl = $this->getEditUrl($id);

        $actions = [
            'edit' => sprintf(
                '<a href="%s">%s</a>',
                esc_url($editUrl),
                esc_html__('Edit', 'cosiana-rental'),
            ),
        ];

        if ($status === 'active') {
            $terminateUrl = wp_nonce_url(
                admin_url('admin.php?page=' . $this->getSlug() . '&action=terminate&id=' . $id),
                'terminate_contract_' . $id,
            );
            $actions['terminate'] = sprintf(
                '<a href="%s" style="color:#d63638;" onclick="return confirm(\'%s\');">%s</a>',
                esc_url($terminateUrl),
                esc_js(__('Are you sure you want to terminate this contract?', 'cosiana-rental')),
                esc_html__('Terminate', 'cosiana-rental'),
            );
        }

        if ($status !== 'active') {
            $deleteUrl = $this->getDeleteUrl($id);
            $actions['delete'] = sprintf(
                '<a href="%s" class="submitdelete" onclick="return confirm(\'%s\');">%s</a>',
                esc_url($deleteUrl),
                esc_js(__('Are you sure you want to delete this contract?', 'cosiana-rental')),
                esc_html__('Delete', 'cosiana-rental'),
            );
        }

        return sprintf(
            '<strong><a href="%s">%s</a></strong>%s',
            esc_url($editUrl),
            $contractNo,
            $this->row_actions($actions),
        );
    }

    /**
     * Render the "rent_amount" column formatted with VND.
     *
     * @param array<string, mixed> $item
     */
    public function column_rent_amount(array $item): string
    {
        $amount = (int) ($item['rent_amount'] ?? 0);

        return esc_html(number_format($amount) . ' VND');
    }

    /**
     * Render the "deposit_amount" column formatted with VND.
     *
     * @param array<string, mixed> $item
     */
    public function column_deposit_amount(array $item): string
    {
        $amount = (int) ($item['deposit_amount'] ?? 0);

        return esc_html(number_format($amount) . ' VND');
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
