<?php

declare(strict_types=1);

namespace Cosiana\Admin\ListTables;

use Cosiana\Core\Database\AbstractRepository;

if (!class_exists('WP_List_Table')) {
    require_once ABSPATH . 'wp-admin/includes/class-wp-list-table.php';
}

abstract class AbstractListTable extends \WP_List_Table
{
    protected AbstractRepository $repository;
    protected int $perPage = 20;

    public function __construct(AbstractRepository $repository)
    {
        $this->repository = $repository;
        parent::__construct([
            'singular' => $this->getSingular(),
            'plural'   => $this->getPlural(),
            'ajax'     => false,
        ]);
    }

    /** @return array<string, string> */
    abstract protected function getColumns(): array;

    /** @return array<string, array{0: string, 1: bool}> */
    abstract protected function getSortableColumns(): array;

    abstract protected function getSlug(): string;

    abstract protected function getSingular(): string;

    abstract protected function getPlural(): string;

    /** @return array<string, string> */
    public function get_columns(): array
    {
        return array_merge(
            ['cb' => '<input type="checkbox" />'],
            $this->getColumns(),
        );
    }

    /** @return array<string, array{0: string, 1: bool}> */
    public function get_sortable_columns(): array
    {
        return $this->getSortableColumns();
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

        if (isset($_GET['status']) && $_GET['status'] !== '') {
            $args['where']['status'] = sanitize_text_field($_GET['status']);
        }

        $result = $this->repository->paginate($this->perPage, $currentPage, $args);

        $this->items = $result['items'];

        $this->set_pagination_args([
            'total_items' => $result['total'],
            'per_page'    => $this->perPage,
        ]);
    }

    /** @return string[] */
    protected function getSearchColumns(): array
    {
        return [];
    }

    /** @param array<string, mixed> $item */
    public function column_cb($item): string
    {
        return sprintf(
            '<input type="checkbox" name="%s[]" value="%d" />',
            $this->_args['singular'],
            (int) $item['id'],
        );
    }

    /** @param array<string, mixed> $item */
    public function column_default($item, $column_name): string
    {
        return esc_html((string) ($item[$column_name] ?? ''));
    }

    /** @return array<string, string> */
    public function get_bulk_actions(): array
    {
        return [
            'bulk-delete' => __('Delete', 'cosiana-rental'),
        ];
    }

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

        $ids = isset($_GET[$this->_args['singular']]) ? array_map('intval', (array) $_GET[$this->_args['singular']]) : [];

        if (!empty($ids)) {
            $this->repository->deleteMany($ids);
        }
    }

    public function getEditUrl(int $id): string
    {
        return admin_url('admin.php?page=' . $this->getSlug() . '&action=edit&id=' . $id);
    }

    public function getDeleteUrl(int $id): string
    {
        return wp_nonce_url(
            admin_url('admin.php?page=' . $this->getSlug() . '&action=delete&id=' . $id),
            'delete_' . $this->getSingular() . '_' . $id,
        );
    }

    public function getCreateUrl(): string
    {
        return admin_url('admin.php?page=' . $this->getSlug() . '&action=new');
    }

    protected function setupColumnHeaders(): void
    {
        $columns  = $this->get_columns();
        $hidden   = get_hidden_columns($this->screen);
        $sortable = $this->get_sortable_columns();

        $this->_column_headers = [$columns, $hidden, $sortable];
    }
}