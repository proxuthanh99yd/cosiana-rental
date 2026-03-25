<?php

declare(strict_types=1);

namespace Cosiana\Admin\ListTables;

class TransferListTable extends AbstractListTable
{
    protected function getSlug(): string
    {
        return 'cosiana-rental-transfers';
    }

    protected function getSingular(): string
    {
        return 'transfer';
    }

    protected function getPlural(): string
    {
        return 'transfers';
    }

    /**
     * Override to omit the checkbox column — transfers are immutable.
     *
     * @return array<string, string>
     */
    public function get_columns(): array
    {
        return $this->getColumns();
    }

    /**
     * @return array<string, string>
     */
    protected function getColumns(): array
    {
        return [
            'contract_no'    => __('Contract', 'cosiana-rental'),
            'from_unit_code' => __('From Unit', 'cosiana-rental'),
            'to_unit_code'   => __('To Unit', 'cosiana-rental'),
            'price_diff'     => __('Price Diff', 'cosiana-rental'),
            'effective_date' => __('Effective Date', 'cosiana-rental'),
            'created_at'     => __('Created', 'cosiana-rental'),
        ];
    }

    /**
     * @return array<string, array{0: string, 1: bool}>
     */
    protected function getSortableColumns(): array
    {
        return [
            'effective_date' => ['effective_date', false],
            'created_at'     => ['created_at', true],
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
     * No bulk actions — transfers are immutable records.
     *
     * @return array<string, string>
     */
    public function get_bulk_actions(): array
    {
        return [];
    }

    /**
     * Render the contract_no column — display only, no row actions.
     *
     * @param array<string, mixed> $item
     */
    public function column_contract_no(array $item): string
    {
        return esc_html((string) ($item['contract_no'] ?? ''));
    }

    /**
     * Render the from_unit_code column.
     *
     * @param array<string, mixed> $item
     */
    public function column_from_unit_code(array $item): string
    {
        return esc_html((string) ($item['from_unit_code'] ?? ''));
    }

    /**
     * Render the to_unit_code column.
     *
     * @param array<string, mixed> $item
     */
    public function column_to_unit_code(array $item): string
    {
        return esc_html((string) ($item['to_unit_code'] ?? ''));
    }

    /**
     * Render the price_diff column with VND formatting and colour coding.
     *
     * Positive values show with a '+' prefix (surcharge).
     * Negative values show in red (discount).
     *
     * @param array<string, mixed> $item
     */
    public function column_price_diff(array $item): string
    {
        $diff = (int) ($item['price_diff'] ?? 0);

        if ($diff === 0) {
            return esc_html('0 VND');
        }

        if ($diff > 0) {
            return esc_html('+' . number_format($diff) . ' VND');
        }

        // Negative — render in red.
        return sprintf(
            '<span style="color:#d63638;">%s</span>',
            esc_html(number_format($diff) . ' VND'),
        );
    }

    /**
     * Render the effective_date column.
     *
     * @param array<string, mixed> $item
     */
    public function column_effective_date(array $item): string
    {
        if (empty($item['effective_date'])) {
            return '&mdash;';
        }

        return esc_html(wp_date('Y-m-d', strtotime((string) $item['effective_date'])));
    }

    /**
     * Render the created_at column.
     *
     * @param array<string, mixed> $item
     */
    public function column_created_at(array $item): string
    {
        if (empty($item['created_at'])) {
            return '&mdash;';
        }

        return esc_html(wp_date('Y-m-d H:i', strtotime((string) $item['created_at'])));
    }
}
