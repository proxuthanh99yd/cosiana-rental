<?php

declare(strict_types=1);

namespace Cosiana\Admin\Controllers;

use Cosiana\Admin\ListTables\AuditLogListTable;
use Cosiana\Core\Http\Request;
use Cosiana\Repositories\AuditLogRepository;
use Cosiana\Services\AuditLogService;

class AuditLogController extends AbstractController
{
    public function __construct(
        private readonly AuditLogService $service,
        private readonly AuditLogRepository $repository
    ) {
    }

    protected function getSlug(): string
    {
        return 'cosiana-rental-audit-logs';
    }

    protected function getNonceAction(): string
    {
        return 'cosiana_audit_log';
    }

    protected function getEntityLabel(): string
    {
        return 'Audit Log';
    }

    /**
     * Audit logs are read-only. Only list view is supported.
     */
    public function index(Request $request): void
    {
        $this->listItems($request);
    }

    protected function listItems(Request $request): void
    {
        $listTable = new AuditLogListTable($this->repository);
        $listTable->prepare_items();

        $this->render('admin/audit-logs/list', [
            'pageTitle' => __('Audit Logs', 'cosiana-rental'),
            'listTable' => $listTable,
            'slug'      => $this->getSlug(),
        ]);
    }

    protected function create(Request $request): void
    {
        $this->redirectToList();
    }

    protected function edit(Request $request): void
    {
        $this->redirectToList();
    }

    protected function performDelete(int $id): void
    {
        throw new \LogicException('Audit log entries cannot be deleted.');
    }

    protected function store(Request $request): void
    {
        $this->redirectToList();
    }

    protected function handleUpdate(Request $request): void
    {
        $this->redirectToList();
    }
}
