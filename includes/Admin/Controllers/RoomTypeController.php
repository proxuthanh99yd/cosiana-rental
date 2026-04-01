<?php

declare(strict_types=1);

namespace Cosiana\Admin\Controllers;

use Cosiana\Admin\ListTables\RoomTypeListTable;
use Cosiana\Core\Http\Request;
use Cosiana\Core\Validation\ValidationException;
use Cosiana\Integrations\AcfRoomTypeIntegration;
use Cosiana\Repositories\PropertyRepository;
use Cosiana\Repositories\RoomTypeRepository;
use Cosiana\Services\RoomTypeService;
use Cosiana\UseCases\RoomTypeManager;

class RoomTypeController extends AbstractController
{
    public function __construct(
        private readonly RoomTypeService $service,
        private readonly RoomTypeManager $useCase,
        private readonly RoomTypeRepository $repository,
        private readonly PropertyRepository $propertyRepo
    ) {
    }

    protected function getSlug(): string
    {
        return 'cosiana-rental-room-types';
    }

    protected function getNonceAction(): string
    {
        return 'cosiana_room_type';
    }

    protected function getEntityLabel(): string
    {
        return 'Room Type';
    }

    protected function listItems(Request $request): void
    {
        $listTable = new RoomTypeListTable($this->repository, $this->propertyRepo);
        $listTable->process_bulk_action();
        $listTable->prepare_items();

        $this->render('admin/room-types/list', [
            'pageTitle' => __('Room Types', 'cosiana-rental'),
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

        $this->render('admin/room-types/form', [
            'pageTitle'   => __('Add New Room Type', 'cosiana-rental'),
            'item'        => null,
            'isEdit'      => false,
            'errors'      => [],
            'formAction'  => admin_url('admin.php?page=' . $this->getSlug() . '&action=new'),
            'nonceAction' => $this->getNonceAction(),
            'label'       => $this->getEntityLabel(),
            'properties'  => $this->getPropertyOptions(),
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

        $this->render('admin/room-types/form', [
            'pageTitle'   => __('Edit Room Type', 'cosiana-rental'),
            'item'        => $item,
            'isEdit'      => true,
            'errors'      => [],
            'formAction'  => admin_url('admin.php?page=' . $this->getSlug() . '&action=edit&id=' . $id),
            'nonceAction' => $this->getNonceAction(),
            'label'       => $this->getEntityLabel(),
            'properties'  => $this->getPropertyOptions(),
        ]);
    }

    protected function store(Request $request): void
    {
        $request->requireNonce($this->getNonceAction());
        $data = $request->only(['property_id', 'name', 'base_price', 'price_type']);

        try {
            $id = $this->useCase->create($data);
            AcfRoomTypeIntegration::saveFields((int) $id);
            $this->addNotice('success', __('Room type created successfully.', 'cosiana-rental'));
            $this->redirectToList();
        } catch (ValidationException $e) {
            $this->render('admin/room-types/form', [
                'pageTitle'   => __('Add New Room Type', 'cosiana-rental'),
                'item'        => $data,
                'isEdit'      => false,
                'errors'      => $this->flattenErrors($e->getErrors()),
                'formAction'  => admin_url('admin.php?page=' . $this->getSlug() . '&action=new'),
                'nonceAction' => $this->getNonceAction(),
                'label'       => $this->getEntityLabel(),
                'properties'  => $this->getPropertyOptions(),
            ]);
        }
    }

    protected function handleUpdate(Request $request): void
    {
        $id = (int) $request->input('id', '0');
        $request->requireNonce($this->getNonceAction());
        $data = $request->only(['property_id', 'name', 'base_price', 'price_type']);

        try {
            $this->useCase->update($id, $data);
            AcfRoomTypeIntegration::saveFields($id);
            $this->addNotice('success', __('Room type updated successfully.', 'cosiana-rental'));
            $this->redirectToEdit($id);
        } catch (ValidationException $e) {
            $this->render('admin/room-types/form', [
                'pageTitle'   => __('Edit Room Type', 'cosiana-rental'),
                'item'        => array_merge($data, ['id' => $id]),
                'isEdit'      => true,
                'errors'      => $this->flattenErrors($e->getErrors()),
                'formAction'  => admin_url('admin.php?page=' . $this->getSlug() . '&action=edit&id=' . $id),
                'nonceAction' => $this->getNonceAction(),
                'label'       => $this->getEntityLabel(),
                'properties'  => $this->getPropertyOptions(),
            ]);
        }
    }

    protected function performDelete(int $id): void
    {
        $this->useCase->delete($id);
    }

    /**
     * Get property options for the dropdown.
     *
     * @return array<int, string> id => name
     */
    private function getPropertyOptions(): array
    {
        $rows = $this->propertyRepo->all(['orderby' => 'name', 'order' => 'ASC']);

        $options = [];
        foreach ($rows as $row) {
            $options[(int) $row['id']] = $row['name'];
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
