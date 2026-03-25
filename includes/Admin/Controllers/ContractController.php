<?php

declare(strict_types=1);

namespace Cosiana\Admin\Controllers;

use Cosiana\Admin\ListTables\ContractListTable;
use Cosiana\Core\Exceptions\BusinessException;
use Cosiana\Core\Http\Request;
use Cosiana\Core\Validation\ValidationException;
use Cosiana\Repositories\ContractRepository;
use Cosiana\Repositories\TenantRepository;
use Cosiana\Repositories\UnitRepository;
use Cosiana\Services\ContractService;
use Cosiana\UseCases\ContractLifecycleManager;

class ContractController extends AbstractController
{
    public function __construct(
        private readonly ContractService $service,
        private readonly ContractLifecycleManager $useCase,
        private readonly ContractRepository $repository,
        private readonly UnitRepository $unitRepo,
        private readonly TenantRepository $tenantRepo
    ) {
    }

    protected function getSlug(): string
    {
        return 'cosiana-rental-contracts';
    }

    protected function getNonceAction(): string
    {
        return 'cosiana_contract';
    }

    protected function getEntityLabel(): string
    {
        return 'Contract';
    }

    /**
     * Override index to add terminate action.
     */
    public function index(Request $request): void
    {
        $action = (string) $request->get('action', 'list');

        match ($action) {
            'new'       => $this->create($request),
            'edit'      => $this->edit($request),
            'delete'    => $this->handleDelete($request),
            'terminate' => $this->handleTerminate($request),
            default     => $this->listItems($request),
        };
    }

    protected function listItems(Request $request): void
    {
        $listTable = new ContractListTable($this->repository);
        $listTable->process_bulk_action();
        $listTable->prepare_items();

        $this->render('admin/contracts/list', [
            'pageTitle' => __('Contracts', 'cosiana-rental'),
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

        $this->render('admin/contracts/form', [
            'pageTitle'   => __('Add New Contract', 'cosiana-rental'),
            'item'        => null,
            'isEdit'      => false,
            'errors'      => [],
            'formAction'  => admin_url('admin.php?page=' . $this->getSlug() . '&action=new'),
            'nonceAction' => $this->getNonceAction(),
            'label'       => $this->getEntityLabel(),
            'units'       => $this->getUnitOptions(),
            'tenants'     => $this->getTenantOptions(),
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

        // Resolve unit code and tenant name for display.
        $unit   = $this->unitRepo->find((int) $item['unit_id']);
        $tenant = $this->tenantRepo->find((int) $item['tenant_id']);

        $item['unit_code']   = $unit['code'] ?? '';
        $item['tenant_name'] = $tenant['name'] ?? '';

        $this->render('admin/contracts/form', [
            'pageTitle'   => __('Edit Contract', 'cosiana-rental'),
            'item'        => $item,
            'isEdit'      => true,
            'errors'      => [],
            'formAction'  => admin_url('admin.php?page=' . $this->getSlug() . '&action=edit&id=' . $id),
            'nonceAction' => $this->getNonceAction(),
            'label'       => $this->getEntityLabel(),
            'units'       => $this->getUnitOptions(),
            'tenants'     => $this->getTenantOptions(),
        ]);
    }

    protected function store(Request $request): void
    {
        $request->requireNonce($this->getNonceAction());
        $data = $request->only(['unit_id', 'tenant_id', 'start_date', 'end_date', 'rent_amount', 'deposit_amount']);

        try {
            $this->useCase->create($data);
            $this->addNotice('success', __('Contract created successfully.', 'cosiana-rental'));
            $this->redirectToList();
        } catch (ValidationException $e) {
            $this->render('admin/contracts/form', [
                'pageTitle'   => __('Add New Contract', 'cosiana-rental'),
                'item'        => $data,
                'isEdit'      => false,
                'errors'      => $this->flattenErrors($e->getErrors()),
                'formAction'  => admin_url('admin.php?page=' . $this->getSlug() . '&action=new'),
                'nonceAction' => $this->getNonceAction(),
                'label'       => $this->getEntityLabel(),
                'units'       => $this->getUnitOptions(),
                'tenants'     => $this->getTenantOptions(),
            ]);
        } catch (BusinessException $e) {
            $this->addNotice('error', $e->getMessage());
            $this->render('admin/contracts/form', [
                'pageTitle'   => __('Add New Contract', 'cosiana-rental'),
                'item'        => $data,
                'isEdit'      => false,
                'errors'      => [],
                'formAction'  => admin_url('admin.php?page=' . $this->getSlug() . '&action=new'),
                'nonceAction' => $this->getNonceAction(),
                'label'       => $this->getEntityLabel(),
                'units'       => $this->getUnitOptions(),
                'tenants'     => $this->getTenantOptions(),
            ]);
        }
    }

    protected function handleUpdate(Request $request): void
    {
        $id = (int) $request->input('id', '0');
        $request->requireNonce($this->getNonceAction());
        $data = $request->only(['rent_amount', 'deposit_amount', 'end_date']);

        try {
            $this->useCase->update($id, $data);
            $this->addNotice('success', __('Contract updated successfully.', 'cosiana-rental'));
            $this->redirectToList();
        } catch (ValidationException $e) {
            $item = $this->repository->findOrFail($id);
            $unit   = $this->unitRepo->find((int) $item['unit_id']);
            $tenant = $this->tenantRepo->find((int) $item['tenant_id']);
            $item['unit_code']   = $unit['code'] ?? '';
            $item['tenant_name'] = $tenant['name'] ?? '';
            $item = array_merge($item, $data);

            $this->render('admin/contracts/form', [
                'pageTitle'   => __('Edit Contract', 'cosiana-rental'),
                'item'        => $item,
                'isEdit'      => true,
                'errors'      => $this->flattenErrors($e->getErrors()),
                'formAction'  => admin_url('admin.php?page=' . $this->getSlug() . '&action=edit&id=' . $id),
                'nonceAction' => $this->getNonceAction(),
                'label'       => $this->getEntityLabel(),
                'units'       => $this->getUnitOptions(),
                'tenants'     => $this->getTenantOptions(),
            ]);
        }
    }

    /**
     * Terminate an active contract.
     */
    private function handleTerminate(Request $request): void
    {
        $id = (int) $request->get('id', '0');

        check_admin_referer('terminate_contract_' . $id);

        try {
            $this->useCase->terminate($id);
            $this->addNotice('success', __('Contract terminated successfully.', 'cosiana-rental'));
        } catch (BusinessException $e) {
            $this->addNotice('error', $e->getMessage());
        }

        $this->redirectToList();
    }

    protected function performDelete(int $id): void
    {
        try {
            $this->useCase->delete($id);
        } catch (BusinessException $e) {
            $this->addNotice('error', $e->getMessage());
            $this->redirectToList();
        }
    }

    /**
     * Build unit options for the dropdown: id => "code"
     *
     * Only show units with status available or reserved.
     *
     * @return array<int, string>
     */
    private function getUnitOptions(): array
    {
        $available = $this->unitRepo->all([
            'where'   => ['status' => 'available'],
            'orderby' => 'code',
            'order'   => 'ASC',
        ]);

        $reserved = $this->unitRepo->all([
            'where'   => ['status' => 'reserved'],
            'orderby' => 'code',
            'order'   => 'ASC',
        ]);

        $rows = array_merge($available, $reserved);

        $options = [];
        foreach ($rows as $row) {
            $options[(int) $row['id']] = (string) $row['code'];
        }

        return $options;
    }

    /**
     * Build tenant options for the dropdown: id => "name"
     *
     * @return array<int, string>
     */
    private function getTenantOptions(): array
    {
        $rows = $this->tenantRepo->all([
            'orderby' => 'name',
            'order'   => 'ASC',
        ]);

        $options = [];
        foreach ($rows as $row) {
            $options[(int) $row['id']] = (string) $row['name'];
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
