<?php

declare(strict_types=1);

namespace Cosiana\Admin\ListTables;

use Cosiana\Core\Database\AbstractRepository;
use Cosiana\Repositories\PropertyRepository;

class RoomTypeListTable extends AbstractListTable
{
    private PropertyRepository $propertyRepo;

    public function __construct(AbstractRepository $repository, PropertyRepository $propertyRepo)
    {
        $this->propertyRepo = $propertyRepo;
        parent::__construct($repository);
    }

    /** @return array<string, string> */
    protected function getColumns(): array
    {
        return [
            'name'          => __('Name', 'cosiana-rental'),
            'property_name' => __('Property', 'cosiana-rental'),
            'price_type'    => __('Price Type', 'cosiana-rental'),
            'base_price'    => __('Base Price', 'cosiana-rental'),
            'created_at'    => __('Created', 'cosiana-rental'),
        ];
    }

    /** @return array<string, array{0: string, 1: bool}> */
    protected function getSortableColumns(): array
    {
        return [
            'name'       => ['name', false],
            'price_type' => ['price_type', false],
            'base_price' => ['base_price', false],
            'created_at' => ['created_at', true],
        ];
    }

    protected function getSlug(): string
    {
        return 'cosiana-rental-room-types';
    }

    protected function getSingular(): string
    {
        return 'room_type';
    }

    protected function getPlural(): string
    {
        return 'room_types';
    }

    /** @return string[] */
    protected function getSearchColumns(): array
    {
        return ['name'];
    }

    public function prepare_items(): void
    {
        $this->setupColumnHeaders();
        $sortableKeys = array_keys($this->getSortableColumns());
        $requestedOrderby = isset($_GET['orderby']) ? sanitize_text_field($_GET['orderby']) : '';
        $orderby = in_array($requestedOrderby, $sortableKeys, true) ? $requestedOrderby : 'id';

        $order = isset($_GET['order']) && strtolower($_GET['order']) === 'asc' ? 'ASC' : 'DESC';
        $currentPage = $this->get_pagenum();
        $search = isset($_GET['s']) ? sanitize_text_field($_GET['s']) : '';

        $args = [
            'orderby' => $orderby,
            'order'   => $order,
        ];

        if ($search !== '') {
            $args['search'] = $search;
            $args['search_columns'] = $this->getSearchColumns();
        }

        if (isset($_GET['property_id']) && $_GET['property_id'] !== '') {
            $args['where']['property_id'] = sanitize_text_field($_GET['property_id']);
        }

        $result = $this->repository->paginate($this->perPage, $currentPage, $args);

        $this->items = $result['items'];
        $this->set_pagination_args([
            'total_items' => $result['total'],
            'per_page'    => $this->perPage,
        ]);
    }

    /**
     * Custom column renderer for the name column with row actions.
     *
     * @param array<string, mixed> $item
     */
    public function column_name($item): string
    {
        $editUrl = $this->getEditUrl((int) $item['id']);
        $deleteUrl = $this->getDeleteUrl((int) $item['id']);

        $actions = [
            'edit'   => sprintf('<a href="%s">%s</a>', esc_url($editUrl), __('Edit', 'cosiana-rental')),
            'delete' => sprintf(
                '<a href="%s" class="cosiana-delete-link">%s</a>',
                esc_url($deleteUrl),
                __('Delete', 'cosiana-rental'),
            ),
        ];

        return sprintf(
            '<strong><a href="%s">%s</a></strong>',
            esc_url($editUrl),
            esc_html($item['name']),
        ) . $this->row_actions($actions);
    }

    /**
     * Custom column renderer for the base_price column.
     *
     * @param array<string, mixed> $item
     */
    public function column_base_price($item): string
    {
        return esc_html(number_format((int) $item['base_price'], 0, ',', '.') . ' VND');
    }

    /**
     * Custom column renderer for the price_type column.
     *
     * @param array<string, mixed> $item
     */
    public function column_price_type($item): string
    {
        $labels = [
            'monthly' => __('Monthly', 'cosiana-rental'),
            'daily'   => __('Daily', 'cosiana-rental'),
        ];

        return esc_html($labels[$item['price_type'] ?? 'monthly'] ?? ($item['price_type'] ?? 'monthly'));
    }

    /**
     * Extra table navigation: property filter dropdown.
     */
    protected function extra_tablenav($which): void
    {
        if ($which !== 'top') {
            return;
        }

        $properties = $this->propertyRepo->all(['orderby' => 'name', 'order' => 'ASC']);
        $currentPropertyId = isset($_GET['property_id']) ? sanitize_text_field($_GET['property_id']) : '';

        echo '<div class="alignleft actions">';
        echo '<select name="property_id">';
        echo '<option value="">' . esc_html__('All Properties', 'cosiana-rental') . '</option>';

        foreach ($properties as $property) {
            printf(
                '<option value="%s"%s>%s</option>',
                esc_attr((string) $property['id']),
                selected($currentPropertyId, (string) $property['id'], false),
                esc_html($property['name']),
            );
        }

        echo '</select>';
        printf(
            '<input type="submit" class="button" value="%s">',
            esc_attr__('Filter', 'cosiana-rental'),
        );
        echo '</div>';
    }
}