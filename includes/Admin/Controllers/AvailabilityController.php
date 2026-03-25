<?php

declare(strict_types=1);

namespace Cosiana\Admin\Controllers;

use Cosiana\Admin\ListTables\AvailabilityListTable;
use Cosiana\Core\Http\Request;
use Cosiana\Repositories\AvailabilityRepository;
use Cosiana\Repositories\UnitRepository;
use Cosiana\Services\AvailabilityService;
use Cosiana\UseCases\AvailabilityManager;

class AvailabilityController extends AbstractController
{
    public function __construct(
        private readonly AvailabilityService $service,
        private readonly AvailabilityManager $useCase,
        private readonly AvailabilityRepository $repository,
        private readonly UnitRepository $unitRepo
    ) {
    }

    protected function getSlug(): string
    {
        return 'cosiana-rental-availability';
    }

    protected function getNonceAction(): string
    {
        return 'cosiana_availability';
    }

    protected function getEntityLabel(): string
    {
        return 'Availability';
    }

    protected function listItems(Request $request): void
    {
        $listTable = new AvailabilityListTable($this->repository, $this->unitRepo);
        $listTable->prepare_items();

        $this->render('admin/availability/list', [
            'pageTitle' => __('Availability', 'cosiana-rental'),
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

        $this->render('admin/availability/form', [
            'pageTitle'   => __('Override Availability', 'cosiana-rental'),
            'errors'      => [],
            'formAction'  => admin_url('admin.php?page=' . $this->getSlug() . '&action=new'),
            'nonceAction' => $this->getNonceAction(),
            'units'       => $this->getUnitOptions(),
            'item'        => null,
        ]);
    }

    protected function edit(Request $request): void
    {
        $this->redirectToList();
    }

    protected function store(Request $request): void
    {
        $request->requireNonce($this->getNonceAction());

        $unitId = (int) $request->input('unit_id', '0');
        $startDate = sanitize_text_field((string) $request->input('start_date', ''));
        $endDate = sanitize_text_field((string) $request->input('end_date', ''));
        $status = sanitize_text_field((string) $request->input('status', ''));

        try {
            $this->useCase->markRange($unitId, $startDate, $endDate, $status);
            $this->addNotice('success', __('Availability updated successfully.', 'cosiana-rental'));
            $this->redirectToList();
        } catch (\InvalidArgumentException $e) {
            $this->render('admin/availability/form', [
                'pageTitle'   => __('Override Availability', 'cosiana-rental'),
                'errors'      => ['general' => $e->getMessage()],
                'formAction'  => admin_url('admin.php?page=' . $this->getSlug() . '&action=new'),
                'nonceAction' => $this->getNonceAction(),
                'units'       => $this->getUnitOptions(),
                'item'        => [
                    'unit_id'    => $unitId,
                    'start_date' => $startDate,
                    'end_date'   => $endDate,
                    'status'     => $status,
                ],
            ]);
        }
    }

    protected function handleUpdate(Request $request): void
    {
        $this->redirectToList();
    }

    protected function performDelete(int $id): void
    {
        $record = $this->repository->find($id);

        if ($record !== null) {
            $this->useCase->manualOverride(
                (int) $record['unit_id'],
                (string) $record['date'],
                'available',
            );
        }
    }

    /**
     * Build unit options for the dropdown: id => code
     *
     * @return array<int, string>
     */
    private function getUnitOptions(): array
    {
        $units = $this->unitRepo->all([
            'orderby' => 'code',
            'order'   => 'ASC',
        ]);

        $options = [];
        foreach ($units as $unit) {
            $options[(int) $unit['id']] = (string) $unit['code'];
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
