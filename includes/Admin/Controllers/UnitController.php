<?php

declare(strict_types=1);

namespace Cosiana\Admin\Controllers;

use Cosiana\Admin\ListTables\UnitListTable;
use Cosiana\Core\Http\Request;
use Cosiana\Core\Validation\ValidationException;
use Cosiana\Repositories\PropertyRepository;
use Cosiana\Repositories\RoomTypeRepository;
use Cosiana\Repositories\UnitRepository;
use Cosiana\Services\UnitService;
use Cosiana\UseCases\UnitManager;

class UnitController extends AbstractController
{
    public function __construct(
        private readonly UnitService $service,
        private readonly UnitManager $useCase,
        private readonly UnitRepository $repository,
        private readonly RoomTypeRepository $roomTypeRepo,
        private readonly PropertyRepository $propertyRepo
    ) {
    }

    protected function getSlug(): string
    {
        return 'cosiana-rental-units';
    }

    protected function getNonceAction(): string
    {
        return 'cosiana_unit';
    }

    protected function getEntityLabel(): string
    {
        return 'Unit';
    }

    protected function listItems(Request $request): void
    {
        $listTable = new UnitListTable($this->repository);
        $listTable->process_bulk_action();
        $listTable->prepare_items();

        $this->render('admin/units/list', [
            'pageTitle' => __('Units', 'cosiana-rental'),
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

        $this->render('admin/units/form', [
            'pageTitle'   => __('Add New Unit', 'cosiana-rental'),
            'item'        => null,
            'isEdit'      => false,
            'errors'      => [],
            'formAction'  => admin_url('admin.php?page=' . $this->getSlug() . '&action=new'),
            'nonceAction' => $this->getNonceAction(),
            'label'       => $this->getEntityLabel(),
            'roomTypes'   => $this->getRoomTypeOptions(),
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

        $this->render('admin/units/form', [
            'pageTitle'   => __('Edit Unit', 'cosiana-rental'),
            'item'        => $item,
            'isEdit'      => true,
            'errors'      => [],
            'formAction'  => admin_url('admin.php?page=' . $this->getSlug() . '&action=edit&id=' . $id),
            'nonceAction' => $this->getNonceAction(),
            'label'       => $this->getEntityLabel(),
            'roomTypes'   => $this->getRoomTypeOptions(),
        ]);
    }

    protected function store(Request $request): void
    {
        $request->requireNonce($this->getNonceAction());
        $data = $request->only(['room_type_id', 'code']);

        try {
            $this->useCase->create($data);
            $this->addNotice('success', __('Unit created successfully.', 'cosiana-rental'));
            $this->redirectToList();
        } catch (ValidationException $e) {
            $this->render('admin/units/form', [
                'pageTitle'   => __('Add New Unit', 'cosiana-rental'),
                'item'        => $data,
                'isEdit'      => false,
                'errors'      => $this->flattenErrors($e->getErrors()),
                'formAction'  => admin_url('admin.php?page=' . $this->getSlug() . '&action=new'),
                'nonceAction' => $this->getNonceAction(),
                'label'       => $this->getEntityLabel(),
                'roomTypes'   => $this->getRoomTypeOptions(),
            ]);
        }
    }

    protected function handleUpdate(Request $request): void
    {
        $id = (int) $request->input('id', '0');
        $request->requireNonce($this->getNonceAction());
        $data = $request->only(['room_type_id', 'code']);

        try {
            $this->useCase->update($id, $data);
            $this->addNotice('success', __('Unit updated successfully.', 'cosiana-rental'));
            $this->redirectToEdit($id);
        } catch (ValidationException $e) {
            $this->render('admin/units/form', [
                'pageTitle'   => __('Edit Unit', 'cosiana-rental'),
                'item'        => array_merge($data, ['id' => $id]),
                'isEdit'      => true,
                'errors'      => $this->flattenErrors($e->getErrors()),
                'formAction'  => admin_url('admin.php?page=' . $this->getSlug() . '&action=edit&id=' . $id),
                'nonceAction' => $this->getNonceAction(),
                'label'       => $this->getEntityLabel(),
                'roomTypes'   => $this->getRoomTypeOptions(),
            ]);
        }
    }

    protected function performDelete(int $id): void
    {
        $this->useCase->delete($id);
    }

    /**
     * Build room type options for the dropdown: id => "RoomTypeName (PropertyName)"
     *
     * @return array<int, string>
     */
    private function getRoomTypeOptions(): array
    {
        /** @var \wpdb $wpdb */
        global $wpdb;

        $roomTypesTable  = $this->roomTypeRepo->getTable();
        $propertiesTable = $this->propertyRepo->getTable();

        $query = "SELECT rt.id, rt.name AS room_type_name, p.name AS property_name
            FROM {$roomTypesTable} rt
            LEFT JOIN {$propertiesTable} p ON rt.property_id = p.id
            ORDER BY p.name ASC, rt.name ASC";

        $rows = $wpdb->get_results($query, ARRAY_A);

        $options = [];
        if (is_array($rows)) {
            foreach ($rows as $row) {
                $rtName = $row['room_type_name'] ?? '';
                $pName  = $row['property_name'] ?? '';
                $label  = $pName !== '' ? "{$rtName} ({$pName})" : $rtName;
                $options[(int) $row['id']] = $label;
            }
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
