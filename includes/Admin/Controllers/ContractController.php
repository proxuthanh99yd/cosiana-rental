<?php

declare(strict_types=1);

namespace Cosiana\Admin\Controllers;

use Cosiana\Admin\ListTables\ContractListTable;
use Cosiana\Core\Exceptions\BusinessException;
use Cosiana\Core\Http\Request;
use Cosiana\Core\Validation\ValidationException;
use Cosiana\Repositories\ContractRepository;
use Cosiana\Repositories\InvoiceRepository;
use Cosiana\Repositories\PaymentRepository;
use Cosiana\Repositories\RefundRepository;
use Cosiana\Repositories\RoomTypeRepository;
use Cosiana\Repositories\TenantRepository;
use Cosiana\Repositories\TransferRepository;
use Cosiana\Repositories\UnitRepository;
use Cosiana\Services\ContractService;
use Cosiana\Services\AuditLogService;
use Cosiana\Services\LedgerService;
use Cosiana\UseCases\ContractLifecycleManager;
use Cosiana\UseCases\RefundManager;

class ContractController extends AbstractController
{
    public function __construct(
        private readonly ContractService $service,
        private readonly ContractLifecycleManager $useCase,
        private readonly ContractRepository $repository,
        private readonly UnitRepository $unitRepo,
        private readonly TenantRepository $tenantRepo,
        private readonly TransferRepository $transferRepo,
        private readonly RoomTypeRepository $roomTypeRepo,
        private readonly InvoiceRepository $invoiceRepo,
        private readonly PaymentRepository $paymentRepo,
        private readonly LedgerService $ledgerService,
        private readonly RefundManager $refundManager,
        private readonly RefundRepository $refundRepo,
        private readonly AuditLogService $auditLogService,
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
            'new'         => $this->create($request),
            'edit'        => $this->edit($request),
            'delete'      => $this->handleDelete($request),
            'terminate'   => $this->handleTerminate($request),
            'change-unit' => $this->changeUnit($request),
            default       => $this->listItems($request),
        };
    }

    protected function listItems(Request $request): void
    {
        $listTable = new ContractListTable($this->repository, $this->service);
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

        $item = null;
        $renewFromId = (int) $request->get('renew_from', '0');
        if ($renewFromId > 0) {
            $oldContract = $this->repository->find($renewFromId);
            if ($oldContract !== null) {
                $item = [
                    'unit_id'        => $oldContract['unit_id'],
                    'tenant_id'      => $oldContract['tenant_id'],
                    'start_date'     => wp_date('Y-m-d'),
                    'end_date'       => '',
                    'rent_amount'    => $oldContract['rent_amount'],
                    'deposit_amount' => $oldContract['deposit_amount'],
                ];
            }
        }

        $this->render('admin/contracts/form', [
            'pageTitle'   => __('Add New Contract', 'cosiana-rental'),
            'item'        => $item,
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

        // Financial data.
        $invoices = $this->invoiceRepo->findByContractId($id);

        $totalInvoiced = 0;
        $totalPaid = 0;
        $totalDepositApplied = 0;
        $invoiceCounts = ['pending' => 0, 'paid' => 0, 'overdue' => 0, 'partial' => 0];
        $depositInvoice = null;
        foreach ($invoices as $inv) {
            $totalInvoiced += (int) ($inv['total_amount'] ?? 0);
            $totalPaid += (int) ($inv['paid_amount'] ?? 0);
            $totalDepositApplied += (int) ($inv['deposit_applied_amount'] ?? 0);
            $invStatus = (string) ($inv['status'] ?? 'pending');
            if (isset($invoiceCounts[$invStatus])) {
                $invoiceCounts[$invStatus]++;
            }
            // Find the deposit invoice (for booking contracts)
            if (($inv['type'] ?? '') === 'deposit' && in_array($invStatus, ['pending', 'partial'], true)) {
                $depositInvoice = $inv;
            }
        }

        $balance = $totalInvoiced - $totalPaid - $totalDepositApplied;

        // Enriched transfers with unit codes.
        $transfers = $this->transferRepo->findByContractId($id);
        foreach ($transfers as &$transfer) {
            $fromUnit = $this->unitRepo->find((int) ($transfer['from_unit_id'] ?? 0));
            $toUnit = $this->unitRepo->find((int) ($transfer['to_unit_id'] ?? 0));
            $transfer['from_unit_code'] = $fromUnit['code'] ?? '#' . $transfer['from_unit_id'];
            $transfer['to_unit_code'] = $toUnit['code'] ?? '#' . $transfer['to_unit_id'];
        }
        unset($transfer);

        $this->render('admin/contracts/form', [
            'pageTitle'     => __('Edit Contract', 'cosiana-rental'),
            'item'          => $item,
            'isEdit'        => true,
            'errors'        => [],
            'formAction'    => admin_url('admin.php?page=' . $this->getSlug() . '&action=edit&id=' . $id),
            'nonceAction'   => $this->getNonceAction(),
            'label'         => $this->getEntityLabel(),
            'units'         => $this->getUnitOptions(),
            'tenants'       => $this->getTenantOptions(),
            'transfers'     => $transfers,
            'slug'          => $this->getSlug(),
            'invoices'             => $invoices,
            'totalInvoiced'        => $totalInvoiced,
            'totalPaid'            => $totalPaid,
            'totalDepositApplied'  => $totalDepositApplied,
            'balance'              => $balance,
            'invoiceCounts'        => $invoiceCounts,
            'depositInvoice'       => $depositInvoice,
            'activityHistory'      => $this->getActivityHistory($id, $invoices),
            'refunds'              => $this->refundRepo->findByContractId($id),
            'vnpayPayments'        => $this->getVnpayPaymentsForContract($invoices),
        ]);
    }

    protected function store(Request $request): void
    {
        $request->requireNonce($this->getNonceAction());
        $data = $request->only(['unit_id', 'tenant_id', 'start_date', 'end_date', 'rent_amount', 'deposit_amount', 'notes']);

        try {
            $id = $this->useCase->create($data);
            $this->addNotice('success', __('Contract created successfully. Deposit invoice has been generated.', 'cosiana-rental'));
            $this->redirectToEdit($id);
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
        $data = $request->only(['rent_amount', 'deposit_amount', 'end_date', 'notes']);

        try {
            $this->useCase->update($id, $data);
            $this->addNotice('success', __('Contract updated successfully.', 'cosiana-rental'));
            $this->redirectToEdit($id);
        } catch (ValidationException $e) {
            $item = $this->repository->findOrFail($id);
            $unit   = $this->unitRepo->find((int) $item['unit_id']);
            $tenant = $this->tenantRepo->find((int) $item['tenant_id']);
            $item['unit_code']   = $unit['code'] ?? '';
            $item['tenant_name'] = $tenant['name'] ?? '';
            $item = array_merge($item, $data);

            // Financial data for re-render.
            $invoices = $this->invoiceRepo->findByContractId($id);
            $totalInvoiced = 0;
            $totalPaid = 0;
            $totalDepositApplied = 0;
            $invoiceCounts = ['pending' => 0, 'paid' => 0, 'overdue' => 0, 'partial' => 0];
            $depositInvoice = null;
            foreach ($invoices as $inv) {
                $totalInvoiced += (int) ($inv['total_amount'] ?? 0);
                $totalPaid += (int) ($inv['paid_amount'] ?? 0);
                $totalDepositApplied += (int) ($inv['deposit_applied_amount'] ?? 0);
                $invStatus = (string) ($inv['status'] ?? 'pending');
                if (isset($invoiceCounts[$invStatus])) {
                    $invoiceCounts[$invStatus]++;
                }
                if (($inv['type'] ?? '') === 'deposit' && in_array($invStatus, ['pending', 'partial'], true)) {
                    $depositInvoice = $inv;
                }
            }

            $transfers = $this->transferRepo->findByContractId($id);
            foreach ($transfers as &$transfer) {
                $fromUnit = $this->unitRepo->find((int) ($transfer['from_unit_id'] ?? 0));
                $toUnit = $this->unitRepo->find((int) ($transfer['to_unit_id'] ?? 0));
                $transfer['from_unit_code'] = $fromUnit['code'] ?? '#' . $transfer['from_unit_id'];
                $transfer['to_unit_code'] = $toUnit['code'] ?? '#' . $transfer['to_unit_id'];
            }
            unset($transfer);

            $this->render('admin/contracts/form', [
                'pageTitle'     => __('Edit Contract', 'cosiana-rental'),
                'item'          => $item,
                'isEdit'        => true,
                'errors'        => $this->flattenErrors($e->getErrors()),
                'formAction'    => admin_url('admin.php?page=' . $this->getSlug() . '&action=edit&id=' . $id),
                'nonceAction'   => $this->getNonceAction(),
                'label'         => $this->getEntityLabel(),
                'units'         => $this->getUnitOptions(),
                'tenants'       => $this->getTenantOptions(),
                'transfers'     => $transfers,
                'slug'          => $this->getSlug(),
                'invoices'             => array_slice($invoices, 0, 5),
                'totalInvoiced'        => $totalInvoiced,
                'totalPaid'            => $totalPaid,
                'totalDepositApplied'  => $totalDepositApplied,
                'balance'              => $this->ledgerService->getBalance('contract', $id),
                'invoiceCounts'        => $invoiceCounts,
                'depositInvoice'       => $depositInvoice,
            ]);
        }
    }

    /**
     * Terminate an active contract (requires POST method).
     */
    private function handleTerminate(Request $request): void
    {
        if (!$request->isPost()) {
            $this->addNotice('error', __('Invalid request method.', 'cosiana-rental'));
            $this->redirectToList();
            return;
        }

        $id = (int) $request->post('id', '0');

        check_admin_referer('terminate_contract_' . $id);

        try {
            $this->useCase->terminate($id);
            $this->addNotice('success', __('Contract terminated successfully.', 'cosiana-rental'));
        } catch (BusinessException $e) {
            $this->addNotice('error', $e->getMessage());
        }

        $this->redirectToList();
    }

    /**
     * Change unit on an active contract (transfer / upgrade / downgrade).
     */
    private function changeUnit(Request $request): void
    {
        $contractId = (int) $request->get('id', '0');
        $contract = $this->repository->findOrFail($contractId);

        if ($request->isPost()) {
            $this->handleChangeUnit($request, $contractId);
            return;
        }

        // Resolve display names.
        $unit   = $this->unitRepo->find((int) $contract['unit_id']);
        $tenant = $this->tenantRepo->find((int) $contract['tenant_id']);

        $contract['unit_code']   = $unit['code'] ?? '';
        $contract['tenant_name'] = $tenant['name'] ?? '';

        $this->render('admin/contracts/change-unit', [
            'pageTitle'      => __('Change Unit', 'cosiana-rental'),
            'item'           => $contract,
            'errors'         => [],
            'formAction'     => admin_url('admin.php?page=' . $this->getSlug() . '&action=change-unit&id=' . $contractId),
            'nonceAction'    => $this->getNonceAction(),
            'availableUnits' => $this->getAvailableUnitOptions((int) $contract['unit_id']),
        ]);
    }

    /**
     * Process POST for change-unit action.
     */
    private function handleChangeUnit(Request $request, int $contractId): void
    {
        $request->requireNonce($this->getNonceAction());
        $data = $request->only(['to_unit_id', 'new_rent', 'effective_date']);

        try {
            $this->useCase->changeUnit($contractId, $data);
            $this->addNotice('success', __('Unit changed successfully.', 'cosiana-rental'));
            $this->redirect(admin_url('admin.php?page=' . $this->getSlug() . '&action=edit&id=' . $contractId));
        } catch (ValidationException $e) {
            $contract = $this->repository->findOrFail($contractId);
            $unit     = $this->unitRepo->find((int) $contract['unit_id']);
            $tenant   = $this->tenantRepo->find((int) $contract['tenant_id']);

            $contract['unit_code']   = $unit['code'] ?? '';
            $contract['tenant_name'] = $tenant['name'] ?? '';

            $this->render('admin/contracts/change-unit', [
                'pageTitle'      => __('Change Unit', 'cosiana-rental'),
                'item'           => $contract,
                'errors'         => $this->flattenErrors($e->getErrors()),
                'formAction'     => admin_url('admin.php?page=' . $this->getSlug() . '&action=change-unit&id=' . $contractId),
                'nonceAction'    => $this->getNonceAction(),
                'availableUnits' => $this->getAvailableUnitOptions((int) $contract['unit_id']),
            ]);
        } catch (BusinessException $e) {
            $this->addNotice('error', $e->getMessage());
            $this->redirect(admin_url('admin.php?page=' . $this->getSlug() . '&action=change-unit&id=' . $contractId));
        }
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
     * Build unit options for available units (excluding a specific unit).
     *
     * Each entry: id => "code — RoomType (base_price VND)"
     *
     * @return array<int, string>
     */
    private function getAvailableUnitOptions(int $excludeUnitId): array
    {
        $rows = $this->unitRepo->all([
            'orderby' => 'code',
            'order'   => 'ASC',
        ]);

        $options = [];
        foreach ($rows as $row) {
            $unitId = (int) $row['id'];
            if ($unitId === $excludeUnitId) {
                continue;
            }

            if ($this->repository->hasActiveContract($unitId)) {
                continue;
            }

            $roomType = $this->roomTypeRepo->find((int) $row['room_type_id']);
            $typeName  = $roomType['name'] ?? '';
            $basePrice = isset($roomType['base_price']) ? number_format((int) $roomType['base_price']) : '0';

            $options[$unitId] = sprintf('%s — %s (%s VND)', $row['code'], $typeName, $basePrice);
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

    /**
     * AJAX: Process a refund from contract's refundable credit.
     */
    public function ajaxRefund(): void
    {
        check_ajax_referer('cosiana_refund', '_nonce');

        if (!current_user_can('manage_options')) {
            wp_send_json_error(['message' => __('Permission denied.', 'cosiana-rental')], 403);
        }

        $contractId = (int) ($_POST['contract_id'] ?? 0);
        $amount = (int) ($_POST['amount'] ?? 0);
        $method = sanitize_text_field($_POST['method'] ?? '');
        $paymentId = !empty($_POST['payment_id']) ? (int) $_POST['payment_id'] : null;
        $reason = !empty($_POST['reason']) ? sanitize_textarea_field($_POST['reason']) : null;

        try {
            $result = $this->refundManager->handle([
                'contract_id' => $contractId,
                'amount'      => $amount,
                'method'      => $method,
                'payment_id'  => $paymentId,
                'reason'      => $reason,
            ]);

            wp_send_json_success([
                'message'      => __('Refund processed successfully.', 'cosiana-rental'),
                'refund_id'    => $result['refund_id'],
                'refunded'     => $result['refunded'],
                'remaining'    => $result['remaining'],
                'vnpay_status' => $result['vnpay_status'] ?? null,
            ]);
        } catch (BusinessException $e) {
            wp_send_json_error(['message' => $e->getMessage()], 422);
        }
    }

    /**
     * AJAX: Return available units (excluding the contract's current unit).
     */
    public function ajaxAvailableUnits(): void
    {
        check_ajax_referer('cosiana_change_unit', '_nonce');

        if (!current_user_can('manage_options')) {
            wp_send_json_error(['message' => __('Permission denied.', 'cosiana-rental')], 403);
        }

        $contractId = (int) ($_GET['contract_id'] ?? 0);
        $contract = $this->repository->find($contractId);

        if ($contract === null) {
            wp_send_json_error(['message' => __('Contract not found.', 'cosiana-rental')], 404);
        }

        $currentUnitId = (int) $contract['unit_id'];
        $rows = $this->unitRepo->all(['orderby' => 'code', 'order' => 'ASC']);

        $units = [];
        foreach ($rows as $row) {
            $unitId = (int) $row['id'];
            if ($unitId === $currentUnitId) {
                continue;
            }

            if ($this->repository->hasActiveContract($unitId)) {
                continue;
            }

            $roomType = $this->roomTypeRepo->find((int) $row['room_type_id']);
            $typeName  = $roomType['name'] ?? '';
            $basePrice = (int) ($roomType['base_price'] ?? 0);

            $units[] = [
                'id'         => $unitId,
                'label'      => sprintf('%s — %s (%s VND)', $row['code'], $typeName, number_format($basePrice)),
                'base_price' => $basePrice,
            ];
        }

        wp_send_json_success(['units' => $units]);
    }

    /**
     * AJAX: Process unit change on an active contract.
     */
    public function ajaxChangeUnit(): void
    {
        check_ajax_referer('cosiana_change_unit', '_nonce');

        if (!current_user_can('manage_options')) {
            wp_send_json_error(['message' => __('Permission denied.', 'cosiana-rental')], 403);
        }

        $contractId    = (int) ($_POST['contract_id'] ?? 0);
        $toUnitId      = (int) ($_POST['to_unit_id'] ?? 0);
        $newRent       = (int) ($_POST['new_rent'] ?? 0);
        $effectiveDate = sanitize_text_field($_POST['effective_date'] ?? '');

        try {
            $this->useCase->changeUnit($contractId, [
                'to_unit_id'     => $toUnitId,
                'new_rent'       => $newRent,
                'effective_date' => $effectiveDate,
            ]);

            wp_send_json_success([
                'message' => __('Unit changed successfully.', 'cosiana-rental'),
            ]);
        } catch (ValidationException $e) {
            $errors = $this->flattenErrors($e->getErrors());
            wp_send_json_error(['message' => implode(' ', $errors)], 422);
        } catch (BusinessException $e) {
            wp_send_json_error(['message' => $e->getMessage()], 422);
        }
    }

    /**
     * Gather activity history for a contract, including related invoices and payments.
     *
     * @param array<int, array<string, mixed>> $invoices
     * @return array<int, array<string, mixed>>
     */
    private function getActivityHistory(int $contractId, array $invoices): array
    {
        $invoiceIds = array_map(fn(array $inv) => (int) $inv['id'], $invoices);

        $paymentIds = [];
        foreach ($invoiceIds as $invoiceId) {
            $payments = $this->paymentRepo->findByInvoiceId($invoiceId);
            foreach ($payments as $payment) {
                $paymentIds[] = (int) $payment['id'];
            }
        }

        $groups = [
            ['entity' => 'contract', 'ids' => [$contractId]],
        ];

        if (!empty($invoiceIds)) {
            $groups[] = ['entity' => 'invoice', 'ids' => $invoiceIds];
        }

        if (!empty($paymentIds)) {
            $groups[] = ['entity' => 'payment', 'ids' => $paymentIds];
        }

        return $this->auditLogService->findByMultipleEntities($groups, 50);
    }

    /**
     * Collect all VNPay-verified payments across invoices for refund dropdown.
     *
     * @param array<int, array<string, mixed>> $invoices
     * @return array<int, array<string, mixed>>
     */
    private function getVnpayPaymentsForContract(array $invoices): array
    {
        $vnpayPayments = [];

        foreach ($invoices as $invoice) {
            $payments = $this->paymentRepo->findByInvoiceId((int) ($invoice['id'] ?? 0));

            foreach ($payments as $payment) {
                if (
                    (string) ($payment['method'] ?? '') === 'vnpay'
                    && (string) ($payment['status'] ?? '') === 'verified'
                ) {
                    $alreadyRefunded = $this->refundRepo->getRefundedAmountByPayment((int) $payment['id']);
                    $remaining = (int) $payment['amount'] - $alreadyRefunded;

                    if ($remaining > 0) {
                        $payment['invoice_no'] = $invoice['invoice_no'] ?? '';
                        $payment['refunded_amount'] = $alreadyRefunded;
                        $payment['refundable_amount'] = $remaining;
                        $vnpayPayments[] = $payment;
                    }
                }
            }
        }

        return $vnpayPayments;
    }
}
