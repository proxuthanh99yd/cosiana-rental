<?php

declare(strict_types=1);

namespace Cosiana\Admin\Controllers;

use Cosiana\Admin\ListTables\PropertyListTable;
use Cosiana\Core\Http\Request;
use Cosiana\Core\Validation\ValidationException;
use Cosiana\Repositories\PropertyRepository;
use Cosiana\Services\PropertyService;
use Cosiana\UseCases\PropertyManager;

class PropertyController extends AbstractController
{
    public function __construct(
        private readonly PropertyService $service,
        private readonly PropertyManager $useCase,
        private readonly PropertyRepository $repository
    ) {
    }

    protected function getSlug(): string
    {
        return 'cosiana-rental';
    }

    protected function getNonceAction(): string
    {
        return 'cosiana_property';
    }

    protected function getEntityLabel(): string
    {
        return 'Property';
    }

    protected function listItems(Request $request): void
    {
        $listTable = new PropertyListTable($this->repository);
        $listTable->process_bulk_action();
        $listTable->prepare_items();

        $this->render('admin/properties/list', [
            'pageTitle' => 'Properties',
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

        $this->render('admin/properties/form', [
            'pageTitle'   => 'Add New Property',
            'item'        => null,
            'isEdit'      => false,
            'errors'      => [],
            'formAction'  => admin_url('admin.php?page=' . $this->getSlug() . '&action=new'),
            'nonceAction' => $this->getNonceAction(),
            'label'       => $this->getEntityLabel(),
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

        $this->render('admin/properties/form', [
            'pageTitle'   => 'Edit Property',
            'item'        => $item,
            'isEdit'      => true,
            'errors'      => [],
            'formAction'  => admin_url('admin.php?page=' . $this->getSlug() . '&action=edit&id=' . $id),
            'nonceAction' => $this->getNonceAction(),
            'label'       => $this->getEntityLabel(),
        ]);
    }

    protected function store(Request $request): void
    {
        $request->requireNonce($this->getNonceAction());
        $data = $request->only(['name', 'address']);

        try {
            $this->useCase->create($data);
            $this->addNotice('success', 'Property created successfully.');
            $this->redirectToList();
        } catch (ValidationException $e) {
            $this->render('admin/properties/form', [
                'pageTitle'   => 'Add New Property',
                'item'        => $data,
                'isEdit'      => false,
                'errors'      => $this->flattenErrors($e->getErrors()),
                'formAction'  => admin_url('admin.php?page=' . $this->getSlug() . '&action=new'),
                'nonceAction' => $this->getNonceAction(),
                'label'       => $this->getEntityLabel(),
            ]);
        }
    }

    protected function handleUpdate(Request $request): void
    {
        $id = (int) $request->input('id', '0');
        $request->requireNonce($this->getNonceAction());
        $data = $request->only(['name', 'address']);

        try {
            $this->useCase->update($id, $data);
            $this->addNotice('success', 'Property updated successfully.');
            $this->redirectToList();
        } catch (ValidationException $e) {
            $this->render('admin/properties/form', [
                'pageTitle'   => 'Edit Property',
                'item'        => array_merge($data, ['id' => $id]),
                'isEdit'      => true,
                'errors'      => $this->flattenErrors($e->getErrors()),
                'formAction'  => admin_url('admin.php?page=' . $this->getSlug() . '&action=edit&id=' . $id),
                'nonceAction' => $this->getNonceAction(),
                'label'       => $this->getEntityLabel(),
            ]);
        }
    }

    protected function performDelete(int $id): void
    {
        $this->useCase->delete($id);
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
