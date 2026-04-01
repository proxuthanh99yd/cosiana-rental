<?php

declare(strict_types=1);

namespace Cosiana\Admin\Controllers;

use Cosiana\Admin\ListTables\TenantListTable;
use Cosiana\Core\Http\Request;
use Cosiana\Core\Validation\ValidationException;
use Cosiana\Repositories\TenantRepository;
use Cosiana\Services\TenantService;
use Cosiana\UseCases\TenantManager;

class TenantController extends AbstractController
{
    public function __construct(
        private readonly TenantService $service,
        private readonly TenantManager $useCase,
        private readonly TenantRepository $repository
    ) {
    }

    protected function getSlug(): string
    {
        return 'cosiana-rental-tenants';
    }

    protected function getNonceAction(): string
    {
        return 'cosiana_tenant';
    }

    protected function getEntityLabel(): string
    {
        return 'Tenant';
    }

    protected function listItems(Request $request): void
    {
        $listTable = new TenantListTable($this->repository);
        $listTable->process_bulk_action();
        $listTable->prepare_items();

        $this->render('admin/tenants/list', [
            'pageTitle' => __('Tenants', 'cosiana-rental'),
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

        $this->render('admin/tenants/form', [
            'pageTitle'   => __('Add New Tenant', 'cosiana-rental'),
            'tenant'      => null,
            'nonceAction' => $this->getNonceAction(),
            'slug'        => $this->getSlug(),
            'errors'      => [],
            'formData'    => [],
        ]);
    }

    protected function edit(Request $request): void
    {
        $id = (int) $request->get('id', '0');

        if ($request->isPost()) {
            $this->handleUpdate($request);
            return;
        }

        $tenant = $this->service->findOrFail($id);

        $this->render('admin/tenants/form', [
            'pageTitle'   => __('Edit Tenant', 'cosiana-rental'),
            'tenant'      => $tenant,
            'nonceAction' => $this->getNonceAction(),
            'slug'        => $this->getSlug(),
            'errors'      => [],
            'formData'    => [],
        ]);
    }

    protected function store(Request $request): void
    {
        $request->requireNonce($this->getNonceAction());

        $data = $request->only(['name', 'phone', 'email', 'id_number']);

        try {
            $this->useCase->create($data);
            $this->addNotice('success', __('Tenant created successfully.', 'cosiana-rental'));
            $this->redirectToList();
        } catch (ValidationException $e) {
            $this->render('admin/tenants/form', [
                'pageTitle'   => __('Add New Tenant', 'cosiana-rental'),
                'tenant'      => null,
                'nonceAction' => $this->getNonceAction(),
                'slug'        => $this->getSlug(),
                'errors'      => $e->getErrors(),
                'formData'    => $data,
            ]);
        }
    }

    protected function handleUpdate(Request $request): void
    {
        $id = (int) $request->get('id', '0');

        $request->requireNonce($this->getNonceAction());

        $data = $request->only(['name', 'phone', 'email', 'id_number']);

        try {
            $this->useCase->update($id, $data);
            $this->addNotice('success', __('Tenant updated successfully.', 'cosiana-rental'));
            $this->redirectToEdit($id);
        } catch (ValidationException $e) {
            $tenant = $this->service->findOrFail($id);

            $this->render('admin/tenants/form', [
                'pageTitle'   => __('Edit Tenant', 'cosiana-rental'),
                'tenant'      => $tenant,
                'nonceAction' => $this->getNonceAction(),
                'slug'        => $this->getSlug(),
                'errors'      => $e->getErrors(),
                'formData'    => $data,
            ]);
        }
    }

    protected function performDelete(int $id): void
    {
        $this->useCase->delete($id);
    }
}
