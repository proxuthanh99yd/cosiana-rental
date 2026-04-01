<?php

declare(strict_types=1);

namespace Cosiana\Admin\ListTables;

class LedgerListTable extends AbstractListTable
{
    /** @return array<string, string> */
    protected function getColumns(): array
    {
        return [
            'entity_type' => __('Entity Type', 'cosiana-rental'),
            'entity_id'   => __('Entity ID', 'cosiana-rental'),
            'entry_type'  => __('Entry Type', 'cosiana-rental'),
            'amount'      => __('Amount', 'cosiana-rental'),
            'description' => __('Description', 'cosiana-rental'),
            'created_at'  => __('Created', 'cosiana-rental'),
        ];
    }

    /** @return array<string, array{0: string, 1: bool}> */
    protected function getSortableColumns(): array
    {
        return [
            'entity_type' => ['entity_type', false],
            'entry_type'  => ['entry_type', false],
            'amount'      => ['amount', false],
            'created_at'  => ['created_at', true],
        ];
    }

    protected function getSlug(): string
    {
        return 'cosiana-rental-ledger';
    }

    protected function getSingular(): string
    {
        return 'ledger_entry';
    }

    protected function getPlural(): string
    {
        return 'ledger_entries';
    }

    /**
     * Override to remove the checkbox column (read-only table).
     *
     * @return array<string, string>
     */
    public function get_columns(): array
    {
        return $this->getColumns();
    }

    /**
     * Override to disable bulk actions (read-only table).
     *
     * @return array<string, string>
     */
    public function get_bulk_actions(): array
    {
        return [];
    }

    /**
     * Render the entry_type column with color styling.
     *
     * @param array<string, mixed> $item
     */
    public function column_entry_type($item): string
    {
        $entryType = (string) ($item['entry_type'] ?? '');

        if ($entryType === 'debit') {
            return '<span style="color:#dc3232;font-weight:600;">' . esc_html__('debit', 'cosiana-rental') . '</span>';
        }

        if ($entryType === 'credit') {
            return '<span style="color:#46b450;font-weight:600;">' . esc_html__('credit', 'cosiana-rental') . '</span>';
        }

        return esc_html($entryType);
    }

    /**
     * Render the amount column formatted as VND.
     *
     * @param array<string, mixed> $item
     */
    public function column_amount($item): string
    {
        $amount = (int) ($item['amount'] ?? 0);

        return esc_html(number_format($amount, 0, ',', '.') . ' VND');
    }

    /**
     * Add entity_type dropdown filter above the table.
     *
     * @param string $which Top or bottom position.
     */
    protected function extra_tablenav($which): void
    {
        if ($which !== 'top') {
            return;
        }

        $entityTypes = ['contract', 'invoice', 'payment', 'transfer'];
        $current = isset($_GET['entity_type']) ? sanitize_text_field($_GET['entity_type']) : '';

        echo '<div class="alignleft actions">';
        echo '<select name="entity_type">';
        echo '<option value="">' . esc_html__('All Entity Types', 'cosiana-rental') . '</option>';

        foreach ($entityTypes as $type) {
            printf(
                '<option value="%s" %s>%s</option>',
                esc_attr($type),
                selected($current, $type, false),
                esc_html(ucfirst($type)),
            );
        }

        echo '</select>';
        submit_button(__('Filter', 'cosiana-rental'), '', 'filter_action', false);
        echo '</div>';
    }

    /**
     * Override prepare_items to support entity_type filter.
     */
    public function prepare_items(): void
    {
        $this->setupColumnHeaders();

        $sortableKeys = array_keys($this->getSortableColumns());
        $requestedOrderby = isset($_GET['orderby']) ? sanitize_text_field($_GET['orderby']) : '';
        $orderby = in_array($requestedOrderby, $sortableKeys, true) ? $requestedOrderby : 'id';

        $order = isset($_GET['order']) && strtolower($_GET['order']) === 'asc' ? 'ASC' : 'DESC';
        $currentPage = $this->get_pagenum();

        $args = [
            'orderby' => $orderby,
            'order'   => $order,
        ];

        if (isset($_GET['entity_type']) && $_GET['entity_type'] !== '') {
            $args['where']['entity_type'] = sanitize_text_field($_GET['entity_type']);
        }

        $result = $this->repository->paginate($this->perPage, $currentPage, $args);

        $this->items = $result['items'];
        $this->set_pagination_args([
            'total_items' => $result['total'],
            'per_page'    => $this->perPage,
        ]);
    }
}