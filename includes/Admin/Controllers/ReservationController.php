<?php

declare(strict_types=1);

namespace Cosiana\Admin\Controllers;

use Cosiana\Admin\ListTables\ReservationListTable;
use Cosiana\Core\Http\Request;
use Cosiana\Core\Validation\ValidationException;
use Cosiana\Repositories\ReservationRepository;
use Cosiana\Repositories\TenantRepository;
use Cosiana\Repositories\UnitRepository;
use Cosiana\Services\ReservationService;
use Cosiana\UseCases\ReservationManager;

class ReservationController extends AbstractController
{
    public function __construct(
        private readonly ReservationService $service,
        private readonly ReservationManager $useCase,
        private readonly ReservationRepository $repository,
        private readonly UnitRepository $unitRepo,
        private readonly TenantRepository $tenantRepo
    ) {
    }

    protected function getSlug(): string
    {
        return 'cosiana-rental-reservations';
    }

    protected function getNonceAction(): string
    {
        return 'cosiana_reservation';
    }

    protected function getEntityLabel(): string
    {
        return 'Reservation';
    }

    /**
     * Override index to add confirm and cancel actions.
     */
    public function index(Request $request): void
    {
        $action = (string) $request->get('action', 'list');

        match ($action) {
            'new'     => $this->create($request),
            'edit'    => $this->edit($request),
            'delete'  => $this->handleDelete($request),
            'confirm' => $this->handleConfirm($request),
            'cancel'  => $this->handleCancel($request),
            default   => $this->listItems($request),
        };
    }

    protected function listItems(Request $request): void
    {
        $listTable = new ReservationListTable($this->repository);
        $listTable->process_bulk_action();
        $listTable->prepare_items();

        $this->render('admin/reservations/list', [
            'pageTitle' => __('Reservations', 'cosiana-rental'),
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

        $this->render('admin/reservations/form', [
            'pageTitle'   => __('Add New Reservation', 'cosiana-rental'),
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

        $this->render('admin/reservations/form', [
            'pageTitle'   => __('Edit Reservation', 'cosiana-rental'),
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
        $data = $request->only(['unit_id', 'tenant_id', 'start_date', 'end_date', 'deposit_amount']);

        try {
            $this->useCase->create($data);
            $this->addNotice('success', __('Reservation created successfully.', 'cosiana-rental'));
            $this->redirectToList();
        } catch (ValidationException $e) {
            $this->render('admin/reservations/form', [
                'pageTitle'   => __('Add New Reservation', 'cosiana-rental'),
                'item'        => $data,
                'isEdit'      => false,
                'errors'      => $this->flattenErrors($e->getErrors()),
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
        $data = $request->only(['unit_id', 'tenant_id', 'start_date', 'end_date', 'deposit_amount']);

        try {
            $this->useCase->update($id, $data);
            $this->addNotice('success', __('Reservation updated successfully.', 'cosiana-rental'));
            $this->redirectToEdit($id);
        } catch (ValidationException $e) {
            $this->render('admin/reservations/form', [
                'pageTitle'   => __('Edit Reservation', 'cosiana-rental'),
                'item'        => array_merge($data, ['id' => $id]),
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

    protected function performDelete(int $id): void
    {
        $this->useCase->delete($id);
    }

    /**
     * Confirm a pending reservation.
     */
    private function handleConfirm(Request $request): void
    {
        $id = (int) $request->get('id', '0');

        check_admin_referer('confirm_reservation_' . $id);

        try {
            $this->useCase->confirm($id);
            $this->addNotice('success', __('Reservation confirmed successfully.', 'cosiana-rental'));
        } catch (\LogicException $e) {
            $this->addNotice('error', $e->getMessage());
        }

        $this->redirectToList();
    }

    /**
     * Cancel a reservation.
     */
    private function handleCancel(Request $request): void
    {
        $id = (int) $request->get('id', '0');

        check_admin_referer('cancel_reservation_' . $id);

        try {
            $this->useCase->cancel($id);
            $this->addNotice('success', __('Reservation cancelled successfully.', 'cosiana-rental'));
        } catch (\LogicException $e) {
            $this->addNotice('error', $e->getMessage());
        }

        $this->redirectToList();
    }

    /**
     * Build unit options for the dropdown: id => "code"
     *
     * @return array<int, string>
     */
    private function getUnitOptions(): array
    {
        $rows = $this->unitRepo->all([
            'orderby' => 'code',
            'order'   => 'ASC',
        ]);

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
