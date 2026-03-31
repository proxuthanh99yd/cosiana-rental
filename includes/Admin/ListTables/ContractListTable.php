<?php

declare(strict_types=1);

namespace Cosiana\Admin\ListTables;

use Cosiana\Core\Database\AbstractRepository;
use Cosiana\Core\Exceptions\BusinessException;
use Cosiana\Services\ContractService;

class ContractListTable extends AbstractListTable
{
    private ContractService $service;

    public function __construct(AbstractRepository $repository, ContractService $service)
    {
        $this->service = $service;
        parent::__construct($repository);
    }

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
            'days_to_expiry' => __('Expiry', 'cosiana-rental'),
            'status'         => __('Status', 'cosiana-rental'),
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
            'end_date'    => ['end_date', false],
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

        foreach (['booking', 'active', 'terminated', 'expired'] as $status) {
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

        if ($status === 'booking') {
            $actions['collect_deposit'] = sprintf(
                '<a href="%s" style="color:#2271b1;font-weight:600;">%s</a>',
                esc_url($editUrl),
                esc_html__('Collect Deposit', 'cosiana-rental'),
            );

            $actions['cancel'] = sprintf(
                '<form method="post" action="%s" style="display:inline;" class="cosiana-terminate-form">'
                . '<input type="hidden" name="id" value="%d">'
                . '%s'
                . '<button type="submit" class="button-link" style="color:#d63638;">%s</button>'
                . '</form>',
                esc_url(admin_url('admin.php?page=' . $this->getSlug() . '&action=terminate')),
                $id,
                wp_nonce_field('terminate_contract_' . $id, '_wpnonce', true, false),
                esc_html__('Cancel Booking', 'cosiana-rental'),
            );
        }

        if ($status === 'active') {
            $changeUnitUrl = admin_url('admin.php?page=' . $this->getSlug() . '&action=change-unit&id=' . $id);
            $actions['change-unit'] = sprintf(
                '<a href="%s">%s</a>',
                esc_url($changeUnitUrl),
                esc_html__('Change Unit', 'cosiana-rental'),
            );

            $actions['terminate'] = sprintf(
                '<form method="post" action="%s" style="display:inline;" class="cosiana-terminate-form">'
                . '<input type="hidden" name="id" value="%d">'
                . '%s'
                . '<button type="submit" class="button-link" style="color:#d63638;">%s</button>'
                . '</form>',
                esc_url(admin_url('admin.php?page=' . $this->getSlug() . '&action=terminate')),
                $id,
                wp_nonce_field('terminate_contract_' . $id, '_wpnonce', true, false),
                esc_html__('Terminate', 'cosiana-rental'),
            );
        }

        if (in_array($status, ['terminated', 'expired'], true)) {
            $renewUrl = admin_url('admin.php?page=' . $this->getSlug() . '&action=new&renew_from=' . $id);
            $actions['renew'] = sprintf(
                '<a href="%s" style="color:#00a32a;">%s</a>',
                esc_url($renewUrl),
                esc_html__('Renew', 'cosiana-rental'),
            );
        }

        if (!in_array($status, ['active', 'booking'], true)) {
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
     * Render the "days_to_expiry" column with urgency badge.
     *
     * @param array<string, mixed> $item
     */
    public function column_days_to_expiry(array $item): string
    {
        $status = (string) ($item['status'] ?? '');
        if ($status !== 'active') {
            return '&mdash;';
        }

        $endDate = $item['end_date'] ?? null;
        if (empty($endDate)) {
            return '&mdash;';
        }

        $end = new \DateTime($endDate);
        $today = new \DateTime(wp_date('Y-m-d'));
        $days = max(0, (int) $today->diff($end)->format('%r%a'));

        $urgency = match (true) {
            $days <= 7  => 'urgent',
            $days <= 30 => 'warn',
            default     => 'ok',
        };

        return sprintf(
            '<span class="cosiana-days-badge cosiana-days--%s">%s</span>',
            esc_attr($urgency),
            esc_html(sprintf(_n('%d day', '%d days', $days, 'cosiana-rental'), $days)),
        );
    }

    /**
     * Render table row with expiry highlight for active contracts.
     *
     * @param array<string, mixed>|object $item
     */
    public function single_row($item): void
    {
        $item = (array) $item;
        $classes = '';

        $status = (string) ($item['status'] ?? '');
        $endDate = $item['end_date'] ?? null;

        if ($status === 'active' && !empty($endDate)) {
            $end = new \DateTime($endDate);
            $today = new \DateTime(wp_date('Y-m-d'));
            $days = (int) $today->diff($end)->format('%r%a');
            if ($days >= 0 && $days <= 30) {
                $classes = 'cosiana-row-expiring';
            }
        }

        echo '<tr class="' . esc_attr($classes) . '">';
        $this->single_row_columns($item);
        echo '</tr>';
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

    /**
     * Override bulk delete to enforce business rules via ContractService.
     *
     * Active and booking contracts cannot be deleted; errors are silently skipped
     * so the remaining items still get processed.
     */
    public function process_bulk_action(): void
    {
        if ($this->current_action() !== 'bulk-delete') {
            return;
        }

        $nonce = $_GET['_wpnonce'] ?? '';
        if (!wp_verify_nonce($nonce, 'bulk-' . $this->getPlural())) {
            wp_die(
                esc_html__('Security check failed.', 'cosiana-rental'),
                esc_html__('Forbidden', 'cosiana-rental'),
                ['response' => 403],
            );
        }

        $ids = isset($_GET[$this->_args['singular']])
            ? array_map('intval', (array) $_GET[$this->_args['singular']])
            : [];

        $skipped = 0;
        foreach ($ids as $id) {
            try {
                $this->service->delete($id);
            } catch (BusinessException) {
                $skipped++;
            }
        }

        if ($skipped > 0) {
            add_settings_error(
                'cosiana_rental',
                'bulk_delete_skipped',
                sprintf(
                    /* translators: %d: number of contracts that could not be deleted */
                    __('%d contract(s) could not be deleted because they are active or in booking status.', 'cosiana-rental'),
                    $skipped,
                ),
                'warning',
            );
        }
    }
}
