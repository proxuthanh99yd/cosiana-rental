<?php

declare(strict_types=1);

namespace Cosiana\Admin\Controllers;

use Cosiana\Admin\ListTables\InvoiceListTable;
use Cosiana\Core\Http\Request;
use Cosiana\Core\Validation\ValidationException;
use Cosiana\Repositories\ContractRepository;
use Cosiana\Repositories\InvoiceRepository;
use Cosiana\Services\InvoiceService;
use Cosiana\UseCases\InvoiceGenerator;

class InvoiceController extends AbstractController
{
    public function __construct(
        private readonly InvoiceService $service,
        private readonly InvoiceGenerator $useCase,
        private readonly InvoiceRepository $repository,
        private readonly ContractRepository $contractRepo
    ) {
    }

    protected function getSlug(): string
    {
        return 'cosiana-rental-invoices';
    }

    protected function getNonceAction(): string
    {
        return 'cosiana_invoice';
    }

    protected function getEntityLabel(): string
    {
        return 'Invoice';
    }

    protected function listItems(Request $request): void
    {
        $listTable = new InvoiceListTable($this->repository);
        $listTable->process_bulk_action();
        $listTable->prepare_items();

        $this->render('admin/invoices/list', [
            'pageTitle' => __('Invoices', 'cosiana-rental'),
            'listTable' => $listTable,
            'createUrl' => $listTable->getCreateUrl(),
            'slug'      => $this->getSlug(),
        ]);
    }

    protected function create(Request $request): void
    {
        if ($request->isPost()) {
            $this->store($request);
            return;
        }

        $this->render('admin/invoices/form', [
            'pageTitle'   => __('Add New Invoice', 'cosiana-rental'),
            'item'        => null,
            'isEdit'      => false,
            'errors'      => [],
            'formAction'  => admin_url('admin.php?page=' . $this->getSlug() . '&action=new'),
            'nonceAction' => $this->getNonceAction(),
            'label'       => $this->getEntityLabel(),
            'contracts'   => $this->getContractOptions(),
        ]);
    }

    protected function edit(Request $request): void
    {
        $id = (int) $request->get('id', '0');

        if ($request->isPost()) {
            $this->handleUpdate($request);
            return;
        }

        $item = $this->repository->findOrFail($id);

        // Load contract info for read-only display
        $contract = $this->contractRepo->find((int) $item['contract_id']);

        $this->render('admin/invoices/form', [
            'pageTitle'   => __('Edit Invoice', 'cosiana-rental'),
            'item'        => $item,
            'isEdit'      => true,
            'errors'      => [],
            'formAction'  => admin_url('admin.php?page=' . $this->getSlug() . '&action=edit&id=' . $id),
            'nonceAction' => $this->getNonceAction(),
            'label'       => $this->getEntityLabel(),
            'contracts'   => $this->getContractOptions(),
            'contract'    => $contract,
        ]);
    }

    protected function store(Request $request): void
    {
        $request->requireNonce($this->getNonceAction());
        $data = $request->only(['contract_id', 'period_start', 'period_end', 'total_amount', 'due_date']);

        try {
            $this->useCase->create($data);
            $this->addNotice('success', __('Invoice created successfully.', 'cosiana-rental'));
            $this->redirectToList();
        } catch (ValidationException $e) {
            $this->render('admin/invoices/form', [
                'pageTitle'   => __('Add New Invoice', 'cosiana-rental'),
                'item'        => $data,
                'isEdit'      => false,
                'errors'      => $this->flattenErrors($e->getErrors()),
                'formAction'  => admin_url('admin.php?page=' . $this->getSlug() . '&action=new'),
                'nonceAction' => $this->getNonceAction(),
                'label'       => $this->getEntityLabel(),
                'contracts'   => $this->getContractOptions(),
            ]);
        }
    }

    protected function handleUpdate(Request $request): void
    {
        $id = (int) $request->input('id', '0');
        $request->requireNonce($this->getNonceAction());
        $data = $request->only(['total_amount', 'due_date', 'period_start', 'period_end']);

        try {
            $this->useCase->update($id, $data);
            $this->addNotice('success', __('Invoice updated successfully.', 'cosiana-rental'));
            $this->redirectToList();
        } catch (ValidationException $e) {
            $item = $this->repository->findOrFail($id);
            $contract = $this->contractRepo->find((int) $item['contract_id']);

            $this->render('admin/invoices/form', [
                'pageTitle'   => __('Edit Invoice', 'cosiana-rental'),
                'item'        => array_merge($item, $data),
                'isEdit'      => true,
                'errors'      => $this->flattenErrors($e->getErrors()),
                'formAction'  => admin_url('admin.php?page=' . $this->getSlug() . '&action=edit&id=' . $id),
                'nonceAction' => $this->getNonceAction(),
                'label'       => $this->getEntityLabel(),
                'contracts'   => $this->getContractOptions(),
                'contract'    => $contract,
            ]);
        }
    }

    protected function performDelete(int $id): void
    {
        $this->useCase->delete($id);
    }

    /**
     * Build contract options for the dropdown: id => "contract_no"
     * Only active contracts are listed.
     *
     * @return array<int, string>
     */
    private function getContractOptions(): array
    {
        $rows = $this->contractRepo->all([
            'where'   => ['status' => 'active'],
            'orderby' => 'contract_no',
            'order'   => 'ASC',
        ]);

        $options = [];
        foreach ($rows as $row) {
            $options[(int) $row['id']] = (string) $row['contract_no'];
        }

        return $options;
    }

    /**
     * Flatten validation errors to first-message-per-field.
     *
     * @param array<string, string[]> $errors
     * @return array<string, string>
     */
    private function flattenErrors(array $errors): array
    {
        $flat = [];
        foreach ($errors as $field => $messages) {
            $flat[$field] = $messages[0] ?? '';
        }
        return $flat;
    }
}
