<?php

declare(strict_types=1);

namespace Cosiana\Admin\ListTables;

class TenantListTable extends AbstractListTable
{
    protected function getSlug(): string
    {
        return 'cosiana-rental-tenants';
    }

    protected function getSingular(): string
    {
        return 'tenant';
    }

    protected function getPlural(): string
    {
        return 'tenants';
    }

    /**
     * @return array<string, string>
     */
    protected function getColumns(): array
    {
        return [
            'name'       => __('Name', 'cosiana-rental'),
            'phone'      => __('Phone', 'cosiana-rental'),
            'email'      => __('Email', 'cosiana-rental'),
            'created_at' => __('Created', 'cosiana-rental'),
        ];
    }

    /**
     * @return array<string, array{0: string, 1: bool}>
     */
    protected function getSortableColumns(): array
    {
        return [
            'name'       => ['name', false],
            'created_at' => ['created_at', true],
        ];
    }

    /**
     * @return string[]
     */
    protected function getSearchColumns(): array
    {
        return ['name', 'phone', 'email'];
    }

    /**
     * Render the "name" column with row actions.
     *
     * @param array<string, mixed> $item
     */
    public function column_name(array $item): string
    {
        $id = (int) $item['id'];
        $name = esc_html((string) $item['name']);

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
                esc_js(__('Are you sure you want to delete this tenant?', 'cosiana-rental')),
                esc_html__('Delete', 'cosiana-rental'),
            ),
        ];

        return sprintf(
            '<strong><a href="%s">%s</a></strong>%s',
            esc_url($editUrl),
            $name,
            $this->row_actions($actions),
        );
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
