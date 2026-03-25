<?php

declare(strict_types=1);

namespace Cosiana\Admin\ListTables;

use Cosiana\Core\Database\AbstractRepository;
use Cosiana\Repositories\UnitRepository;

class AvailabilityListTable extends AbstractListTable
{
    private UnitRepository $unitRepo;

    public function __construct(AbstractRepository $repository, UnitRepository $unitRepo)
    {
        $this->unitRepo = $unitRepo;
        parent::__construct($repository);
    }

    protected function getSlug(): string
    {
        return 'cosiana-rental-availability';
    }

    protected function getSingular(): string
    {
        return 'availability';
    }

    protected function getPlural(): string
    {
        return 'availabilities';
    }

    /**
     * @return array<string, string>
     */
    protected function getColumns(): array
    {
        return [
            'unit_code' => __('Unit', 'cosiana-rental'),
            'date'      => __('Date', 'cosiana-rental'),
            'status'    => __('Status', 'cosiana-rental'),
        ];
    }

    /**
     * @return array<string, array{0: string, 1: bool}>
     */
    protected function getSortableColumns(): array
    {
        return [
            'unit_code' => ['unit_code', false],
            'date'      => ['date', true],
            'status'    => ['status', false],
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
     * Override get_columns to remove the checkbox column (read-only list).
     *
     * @return array<string, string>
     */
    public function get_columns(): array
    {
        return $this->getColumns();
    }

    /**
     * No bulk actions for availability (read-only list).
     *
     * @return array<string, string>
     */
    public function get_bulk_actions(): array
    {
        return [];
    }

    /**
     * Override prepare_items to pass unit_id, status, and month/year filters.
     */
    public function prepare_items(): void
    {
        $sortableKeys = array_keys($this->getSortableColumns());
        $requestedOrderby = isset($_GET['orderby']) ? sanitize_text_field($_GET['orderby']) : '';
        $orderby = in_array($requestedOrderby, $sortableKeys, true) ? $requestedOrderby : 'date';

        $order = isset($_GET['order']) && strtolower($_GET['order']) === 'asc' ? 'ASC' : 'DESC';
        $currentPage = $this->get_pagenum();
        $search = isset($_GET['s']) ? sanitize_text_field($_GET['s']) : '';

        $args = [
            'orderby' => $orderby,
            'order'   => $order,
        ];

        if ($search !== '') {
            $args['search'] = $search;
        }

        // Unit filter
        if (isset($_GET['unit_id']) && $_GET['unit_id'] !== '') {
            $args['where']['unit_id'] = (int) $_GET['unit_id'];
        }

        // Status filter
        if (isset($_GET['status']) && $_GET['status'] !== '') {
            $args['where']['status'] = sanitize_text_field($_GET['status']);
        }

        // Month/year filter
        if (isset($_GET['avail_month']) && $_GET['avail_month'] !== '') {
            $args['where']['month'] = (int) $_GET['avail_month'];
        }

        if (isset($_GET['avail_year']) && $_GET['avail_year'] !== '') {
            $args['where']['year'] = (int) $_GET['avail_year'];
        }

        $result = $this->repository->paginate($this->perPage, $currentPage, $args);

        $this->items = $result['items'];
        $this->set_pagination_args([
            'total_items' => $result['total'],
            'per_page'    => $this->perPage,
        ]);
    }

    /**
     * Render the "unit_code" column.
     *
     * @param array<string, mixed> $item
     */
    public function column_unit_code(array $item): string
    {
        return esc_html((string) ($item['unit_code'] ?? '—'));
    }

    /**
     * Render the "date" column in a readable format.
     *
     * @param array<string, mixed> $item
     */
    public function column_date(array $item): string
    {
        if (empty($item['date'])) {
            return '&mdash;';
        }

        return esc_html(wp_date('D, M j, Y', strtotime($item['date'])));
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
     * Extra table navigation: unit dropdown + status dropdown + month/year filter.
     *
     * @param string $which Top or bottom position.
     */
    protected function extra_tablenav($which): void
    {
        if ($which !== 'top') {
            return;
        }

        $currentUnitId = isset($_GET['unit_id']) ? (int) $_GET['unit_id'] : 0;
        $currentStatus = isset($_GET['status']) ? sanitize_text_field($_GET['status']) : '';
        $currentMonth = isset($_GET['avail_month']) ? (int) $_GET['avail_month'] : 0;
        $currentYear = isset($_GET['avail_year']) ? (int) $_GET['avail_year'] : 0;

        $units = $this->unitRepo->all([
            'orderby' => 'code',
            'order'   => 'ASC',
        ]);

        $statuses = [
            ''          => __('All Statuses', 'cosiana-rental'),
            'available' => __('Available', 'cosiana-rental'),
            'reserved'  => __('Reserved', 'cosiana-rental'),
            'occupied'  => __('Occupied', 'cosiana-rental'),
        ];

        $months = [
            0  => __('All Months', 'cosiana-rental'),
            1  => __('January', 'cosiana-rental'),
            2  => __('February', 'cosiana-rental'),
            3  => __('March', 'cosiana-rental'),
            4  => __('April', 'cosiana-rental'),
            5  => __('May', 'cosiana-rental'),
            6  => __('June', 'cosiana-rental'),
            7  => __('July', 'cosiana-rental'),
            8  => __('August', 'cosiana-rental'),
            9  => __('September', 'cosiana-rental'),
            10 => __('October', 'cosiana-rental'),
            11 => __('November', 'cosiana-rental'),
            12 => __('December', 'cosiana-rental'),
        ];

        $thisYear = (int) date('Y');
        $yearRange = range($thisYear - 2, $thisYear + 2);
        ?>
        <div class="alignleft actions">
            <select name="unit_id">
                <option value=""><?php esc_html_e('All Units', 'cosiana-rental'); ?></option>
                <?php foreach ($units as $unit): ?>
                    <option value="<?php echo esc_attr((string) $unit['id']); ?>"<?php selected($currentUnitId, (int) $unit['id']); ?>>
                        <?php echo esc_html((string) $unit['code']); ?>
                    </option>
                <?php endforeach; ?>
            </select>

            <select name="status">
                <?php foreach ($statuses as $value => $label): ?>
                    <option value="<?php echo esc_attr($value); ?>"<?php selected($currentStatus, $value); ?>>
                        <?php echo esc_html($label); ?>
                    </option>
                <?php endforeach; ?>
            </select>

            <select name="avail_month">
                <?php foreach ($months as $value => $label): ?>
                    <option value="<?php echo esc_attr((string) $value); ?>"<?php selected($currentMonth, $value); ?>>
                        <?php echo esc_html($label); ?>
                    </option>
                <?php endforeach; ?>
            </select>

            <select name="avail_year">
                <option value=""><?php esc_html_e('All Years', 'cosiana-rental'); ?></option>
                <?php foreach ($yearRange as $year): ?>
                    <option value="<?php echo esc_attr((string) $year); ?>"<?php selected($currentYear, $year); ?>>
                        <?php echo esc_html((string) $year); ?>
                    </option>
                <?php endforeach; ?>
            </select>

            <?php submit_button(__('Filter', 'cosiana-rental'), '', 'filter_action', false); ?>
        </div>
        <?php
    }
}
