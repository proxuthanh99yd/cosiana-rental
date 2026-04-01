<?php

declare(strict_types=1);

namespace Cosiana\Admin\Controllers;

use Cosiana\Core\Http\Request;

abstract class AbstractController
{
    abstract protected function getSlug(): string;

    abstract protected function getNonceAction(): string;

    abstract protected function getEntityLabel(): string;

    public function index(Request $request): void
    {
        $action = (string) $request->get('action', 'list');

        match ($action) {
            'new'    => $this->create($request),
            'edit'   => $this->edit($request),
            'delete' => $this->handleDelete($request),
            default  => $this->listItems($request),
        };
    }

    abstract protected function listItems(Request $request): void;

    abstract protected function create(Request $request): void;

    abstract protected function edit(Request $request): void;

    abstract protected function performDelete(int $id): void;

    abstract protected function store(Request $request): void;

    abstract protected function handleUpdate(Request $request): void;

    protected function handleDelete(Request $request): void
    {
        $id = (int) $request->get('id', '0');

        check_admin_referer('delete_' . strtolower($this->getEntityLabel()) . '_' . $id);

        $this->performDelete($id);

        $this->addNotice('success', __('Deleted successfully.', 'cosiana-rental'));
        $this->redirectToList();
    }

    /** @param array<string, mixed> $data */
    protected function render(string $template, array $data = []): void
    {
        extract($data, EXTR_SKIP);
        include COSIANA_RENTAL_DIR . 'templates/' . $template . '.php';
    }

    protected function addNotice(string $type, string $message): void
    {
        /** @var array<int, array{type: string, message: string}> $notices */
        $notices = get_transient('cosiana_rental_notices') ?: [];
        $notices[] = ['type' => $type, 'message' => $message];
        set_transient('cosiana_rental_notices', $notices, 30);
    }

    protected function redirect(string $url): never
    {
        if (!headers_sent()) {
            wp_safe_redirect($url);
            exit;
        }

        // Fallback when headers were already sent by another plugin.
        printf(
            '<script>window.location.replace(%s);</script>'
            . '<noscript><meta http-equiv="refresh" content="0;url=%s"></noscript>',
            wp_json_encode($url),
            esc_url($url),
        );
        exit;
    }

    protected function redirectToList(): never
    {
        $this->redirect(admin_url('admin.php?page=' . $this->getSlug()));
    }

    protected function redirectToEdit(int $id): never
    {
        $this->redirect(admin_url('admin.php?page=' . $this->getSlug() . '&action=edit&id=' . $id));
    }

    protected function getListUrl(): string
    {
        return admin_url('admin.php?page=' . $this->getSlug());
    }
}
