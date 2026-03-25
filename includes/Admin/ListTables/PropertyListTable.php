<?php

declare(strict_types=1);

namespace Cosiana\Admin\ListTables;

class PropertyListTable extends AbstractListTable
{
    /** @return array<string, string> */
    protected function getColumns(): array
    {
        return [
            'name'       => 'Name',
            'address'    => 'Address',
            'created_at' => 'Created',
        ];
    }

    /** @return array<string, array{0: string, 1: bool}> */
    protected function getSortableColumns(): array
    {
        return [
            'name'       => ['name', false],
            'created_at' => ['created_at', true],
        ];
    }

    protected function getSlug(): string
    {
        return 'cosiana-rental';
    }

    protected function getSingular(): string
    {
        return 'property';
    }

    protected function getPlural(): string
    {
        return 'properties';
    }

    /** @return string[] */
    protected function getSearchColumns(): array
    {
        return ['name', 'address'];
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
            'edit'   => sprintf('<a href="%s">Edit</a>', esc_url($editUrl)),
            'delete' => sprintf(
                '<a href="%s" class="cosiana-delete-link">Delete</a>',
                esc_url($deleteUrl),
            ),
        ];

        return sprintf(
            '<strong><a href="%s">%s</a></strong>',
            esc_url($editUrl),
            esc_html($item['name']),
        ) . $this->row_actions($actions);
    }
}
