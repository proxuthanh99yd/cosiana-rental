<?php

declare(strict_types=1);

namespace Cosiana\Admin\ListTables;

class AuditLogListTable extends AbstractListTable
{
    protected function getSlug(): string
    {
        return 'cosiana-rental-audit-logs';
    }

    protected function getSingular(): string
    {
        return 'audit_log';
    }

    protected function getPlural(): string
    {
        return 'audit_logs';
    }

    /**
     * @return array<string, string>
     */
    protected function getColumns(): array
    {
        return [
            'action'     => __('Action', 'cosiana-rental'),
            'entity'     => __('Entity', 'cosiana-rental'),
            'entity_id'  => __('Entity ID', 'cosiana-rental'),
            'after_data' => __('Data', 'cosiana-rental'),
            'user_id'    => __('User', 'cosiana-rental'),
            'created_at' => __('Date', 'cosiana-rental'),
        ];
    }

    /**
     * @return array<string, array{0: string, 1: bool}>
     */
    protected function getSortableColumns(): array
    {
        return [
            'action'     => ['action', false],
            'entity'     => ['entity', false],
            'created_at' => ['created_at', true],
        ];
    }

    /**
     * No checkboxes for audit logs.
     *
     * @return array<string, string>
     */
    public function get_columns(): array
    {
        return $this->getColumns();
    }

    /**
     * No bulk actions for audit logs.
     *
     * @return array<string, string>
     */
    public function get_bulk_actions(): array
    {
        return [];
    }

    /**
     * Entity filter tabs.
     *
     * @return array<string, string>
     */
    protected function get_views(): array
    {
        $currentEntity = isset($_GET['entity']) ? sanitize_text_field($_GET['entity']) : '';

        $views = [];

        $views['all'] = sprintf(
            '<a href="%s"%s>%s</a>',
            esc_url(admin_url('admin.php?page=' . $this->getSlug())),
            $currentEntity === '' ? ' class="current"' : '',
            __('All', 'cosiana-rental'),
        );

        $entities = ['property', 'tenant', 'unit', 'room_type', 'reservation', 'contract', 'invoice', 'payment', 'transfer', 'ledger'];

        foreach ($entities as $entity) {
            $count = $this->repository->count(['entity' => $entity]);
            if ($count > 0) {
                $views[$entity] = sprintf(
                    '<a href="%s"%s>%s <span class="count">(%d)</span></a>',
                    esc_url(admin_url('admin.php?page=' . $this->getSlug() . '&entity=' . $entity)),
                    $currentEntity === $entity ? ' class="current"' : '',
                    ucfirst(str_replace('_', ' ', $entity)),
                    $count,
                );
            }
        }

        return $views;
    }

    /**
     * Override prepare_items to handle entity filter via URL param.
     */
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
        }

        if (isset($_GET['entity']) && $_GET['entity'] !== '') {
            $args['where']['entity'] = sanitize_text_field($_GET['entity']);
        }

        $result = $this->repository->paginate($this->perPage, $currentPage, $args);

        $this->items = $result['items'];
        $this->set_pagination_args([
            'total_items' => $result['total'],
            'per_page'    => $this->perPage,
        ]);
    }

    /**
     * Render the "action" column.
     *
     * @param array<string, mixed> $item
     */
    public function column_action(array $item): string
    {
        $action = (string) ($item['action'] ?? '');

        return sprintf(
            '<strong>%s</strong>',
            esc_html($action),
        );
    }

    /**
     * Render the "entity" column.
     *
     * @param array<string, mixed> $item
     */
    public function column_entity(array $item): string
    {
        $entity = (string) ($item['entity'] ?? '');

        return esc_html(ucfirst(str_replace('_', ' ', $entity)));
    }

    /**
     * Render the "after_data" column with truncated JSON.
     *
     * @param array<string, mixed> $item
     */
    public function column_after_data(array $item): string
    {
        $data = (string) ($item['after_data'] ?? '');

        if ($data === '') {
            return '&mdash;';
        }

        $truncated = mb_strlen($data) > 100 ? mb_substr($data, 0, 100) . '...' : $data;

        return sprintf(
            '<code title="%s">%s</code>',
            esc_attr($data),
            esc_html($truncated),
        );
    }

    /**
     * Render the "user_id" column with username.
     *
     * @param array<string, mixed> $item
     */
    public function column_user_id(array $item): string
    {
        $userId = (int) ($item['user_id'] ?? 0);

        if ($userId === 0) {
            return esc_html__('System', 'cosiana-rental');
        }

        $user = get_userdata($userId);

        if ($user === false) {
            return sprintf('#%d', $userId);
        }

        return esc_html($user->display_name);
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

        return esc_html(wp_date('Y-m-d H:i:s', strtotime($item['created_at'])));
    }
}