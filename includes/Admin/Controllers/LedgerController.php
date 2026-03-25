<?php

declare(strict_types=1);

namespace Cosiana\Admin\Controllers;

use Cosiana\Admin\ListTables\LedgerListTable;
use Cosiana\Core\Exceptions\BusinessException;
use Cosiana\Core\Http\Request;
use Cosiana\Repositories\LedgerRepository;

class LedgerController extends AbstractController
{
    public function __construct(
        private readonly LedgerRepository $repository
    ) {
    }

    protected function getSlug(): string
    {
        return 'cosiana-rental-ledger';
    }

    protected function getNonceAction(): string
    {
        return 'cosiana_ledger';
    }

    protected function getEntityLabel(): string
    {
        return 'Ledger Entry';
    }

    protected function listItems(Request $request): void
    {
        $listTable = new LedgerListTable($this->repository);
        $listTable->prepare_items();

        $this->render('admin/ledger/list', [
            'pageTitle' => __('Ledger', 'cosiana-rental'),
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

    protected function store(Request $request): void
    {
        $this->redirectToList();
    }

    protected function handleUpdate(Request $request): void
    {
        $this->redirectToList();
    }

    protected function performDelete(int $id): void
    {
        throw new BusinessException('Ledger entries cannot be deleted.', 'LEDGER_DELETE_FORBIDDEN');
    }
}
