<?php

declare(strict_types=1);

namespace Cosiana\Admin\Controllers;

use Cosiana\Admin\ListTables\TransferListTable;
use Cosiana\Core\Exceptions\BusinessException;
use Cosiana\Core\Http\Request;
use Cosiana\Core\Validation\ValidationException;
use Cosiana\Repositories\ContractRepository;
use Cosiana\Repositories\TransferRepository;
use Cosiana\Repositories\UnitRepository;
use Cosiana\Services\TransferService;
use Cosiana\UseCases\TransferManager;

class TransferController extends AbstractController
{
    public function __construct(
        private readonly TransferService $service,
        private readonly TransferManager $useCase,
        private readonly TransferRepository $repository,
        private readonly ContractRepository $contractRepo,
        private readonly UnitRepository $unitRepo
    ) {
    }

    protected function getSlug(): string
    {
        return 'cosiana-rental-transfers';
    }

    protected function getNonceAction(): string
    {
        return 'cosiana_transfer';
    }

    protected function getEntityLabel(): string
    {
        return 'Transfer';
    }

    protected function listItems(Request $request): void
    {
        $listTable = new TransferListTable($this->repository);
        $listTable->prepare_items();

        $this->render('admin/transfers/list', [
            'pageTitle' => __('Transfers', 'cosiana-rental'),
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

        $this->render('admin/transfers/form', [
            'pageTitle'   => __('Add New Transfer', 'cosiana-rental'),
            'item'        => null,
            'isEdit'      => false,
            'errors'      => [],
            'formAction'  => admin_url('admin.php?page=' . $this->getSlug() . '&action=new'),
            'nonceAction' => $this->getNonceAction(),
            'label'       => $this->getEntityLabel(),
            'contracts'   => $this->getActiveContractOptions(),
            'units'       => $this->getAllUnitOptions(),
        ]);
    }

    /**
     * Transfers are immutable records — edit is not supported.
     * Redirect any edit action back to the list.
     */
    protected function edit(Request $request): void
    {
        $this->redirectToList();
    }

    protected function store(Request $request): void
    {
        $request->requireNonce($this->getNonceAction());
        $data = $request->only(['contract_id', 'from_unit_id', 'to_unit_id', 'price_diff', 'effective_date']);

        try {
            $this->useCase->create($data);
            $this->addNotice('success', __('Transfer created successfully.', 'cosiana-rental'));
            $this->redirectToList();
        } catch (ValidationException $e) {
            $this->render('admin/transfers/form', [
                'pageTitle'   => __('Add New Transfer', 'cosiana-rental'),
                'item'        => $data,
                'isEdit'      => false,
                'errors'      => $this->flattenErrors($e->getErrors()),
                'formAction'  => admin_url('admin.php?page=' . $this->getSlug() . '&action=new'),
                'nonceAction' => $this->getNonceAction(),
                'label'       => $this->getEntityLabel(),
                'contracts'   => $this->getActiveContractOptions(),
                'units'       => $this->getAllUnitOptions(),
            ]);
        } catch (BusinessException $e) {
            $this->addNotice('error', $e->getMessage());
            $this->render('admin/transfers/form', [
                'pageTitle'   => __('Add New Transfer', 'cosiana-rental'),
                'item'        => $data,
                'isEdit'      => false,
                'errors'      => [],
                'formAction'  => admin_url('admin.php?page=' . $this->getSlug() . '&action=new'),
                'nonceAction' => $this->getNonceAction(),
                'label'       => $this->getEntityLabel(),
                'contracts'   => $this->getActiveContractOptions(),
                'units'       => $this->getAllUnitOptions(),
            ]);
        }
    }

    /**
     * Transfers are immutable — update is not supported.
     * Redirect any update attempt back to the list.
     */
    protected function handleUpdate(Request $request): void
    {
        $this->redirectToList();
    }

    protected function performDelete(int $id): void
    {
        $this->useCase->delete($id);
    }

    /**
     * Build active contract options for the dropdown.
     *
     * Format: id => "CSN-2026-0001 (Unit A101)"
     *
     * @return array<int, string>
     */
    private function getActiveContractOptions(): array
    {
        global $wpdb;

        $contractsTable = $wpdb->prefix . 'cosiana_contracts';
        $unitsTable     = $wpdb->prefix . 'cosiana_units';

        $rows = $wpdb->get_results(
            "SELECT c.id, c.contract_no, u.code AS unit_code
             FROM {$contractsTable} c
             LEFT JOIN {$unitsTable} u ON c.unit_id = u.id
             WHERE c.status = 'active'
             ORDER BY c.contract_no ASC",
            ARRAY_A,
        );

        $options = [];
        if (is_array($rows)) {
            foreach ($rows as $row) {
                $label = $row['contract_no'];
                if (!empty($row['unit_code'])) {
                    $label .= ' (' . $row['unit_code'] . ')';
                }
                $options[(int) $row['id']] = $label;
            }
        }

        return $options;
    }

    /**
     * Build all unit options for the to_unit_id dropdown.
     *
     * @return array<int, string>
     */
    private function getAllUnitOptions(): array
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
