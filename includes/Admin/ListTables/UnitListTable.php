<?php

declare(strict_types=1);

namespace Cosiana\Admin\ListTables;

class UnitListTable extends AbstractListTable
{
    protected function getSlug(): string
    {
        return 'cosiana-rental-units';
    }

    protected function getSingular(): string
    {
        return 'unit';
    }

    protected function getPlural(): string
    {
        return 'units';
    }

    /**
     * @return array<string, string>
     */
    protected function getColumns(): array
    {
        return [
            'code'           => __('Code', 'cosiana-rental'),
            'room_type_name' => __('Room Type', 'cosiana-rental'),
            'property_name'  => __('Property', 'cosiana-rental'),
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
            'code'       => ['code', false],
            'status'     => ['status', false],
            'created_at' => ['created_at', true],
        ];
    }

    /**
     * @return string[]
     */
    protected function getSearchColumns(): array
    {
        return ['code'];
    }

    /**
     * Render the "code" column with row actions.
     *
     * @param array<string, mixed> $item
     */
    public function column_code(array $item): string
    {
        $id = (int) $item['id'];
        $code = esc_html((string) $item['code']);

        $editUrl = $this->getEditUrl($id);
        $deleteUrl = $this->getDeleteUrl($id);

        $actions = [
            'edit'   => sprintf(
                '<a href="%s">%s</a>',
                esc_url($editUrl),
                esc_html__('Edit', 'cosiana-rental'),
            ),
            'delete' => sprintf(
                '<a href="%s" class="submitdelete" onclick="return confirm(\'%s\');">%s</a>',
                esc_url($deleteUrl),
                esc_js(__('Are you sure you want to delete this unit?', 'cosiana-rental')),
                esc_html__('Delete', 'cosiana-rental'),
            ),
        ];

        return sprintf(
            '<strong><a href="%s">%s</a></strong>%s',
            esc_url($editUrl),
            $code,
            $this->row_actions($actions),
        );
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

    /**
     * Extra table navigation: status filter dropdown.
     *
     * @param string $which Top or bottom position.
     */
    protected function extra_tablenav($which): void
    {
        if ($which !== 'top') {
            return;
        }

        $currentStatus = isset($_GET['status']) ? sanitize_text_field($_GET['status']) : '';
        $statuses = [
            ''          => __('All Statuses', 'cosiana-rental'),
            'available' => __('Available', 'cosiana-rental'),
            'reserved'  => __('Reserved', 'cosiana-rental'),
            'occupied'  => __('Occupied', 'cosiana-rental'),
        ];
        ?>
        <div class="alignleft actions">
            <select name="status">
                <?php foreach ($statuses as $value => $label): ?>
                    <option value="<?php echo esc_attr($value); ?>"<?php selected($currentStatus, $value); ?>>
                        <?php echo esc_html($label); ?>
                    </option>
                <?php endforeach; ?>
            </select>
            <?php
            submit_button(__('Filter', 'cosiana-rental'), '', 'filter_action', false);
            ?>
        </div>
        <?php
    }
}
