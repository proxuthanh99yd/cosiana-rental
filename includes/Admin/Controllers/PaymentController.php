<?php

declare(strict_types=1);

namespace Cosiana\Admin\Controllers;

use Cosiana\Admin\ListTables\PaymentListTable;
use Cosiana\Core\Exceptions\BusinessException;
use Cosiana\Core\Http\Request;
use Cosiana\Core\Validation\ValidationException;
use Cosiana\Repositories\InvoiceRepository;
use Cosiana\Repositories\PaymentRepository;
use Cosiana\Services\PaymentService;
use Cosiana\UseCases\PaymentVerifierManager;

class PaymentController extends AbstractController
{
    public function __construct(
        private readonly PaymentService $service,
        private readonly PaymentVerifierManager $useCase,
        private readonly PaymentRepository $repository,
        private readonly InvoiceRepository $invoiceRepo
    ) {
    }

    protected function getSlug(): string
    {
        return 'cosiana-rental-payments';
    }

    protected function getNonceAction(): string
    {
        return 'cosiana_payment';
    }

    protected function getEntityLabel(): string
    {
        return 'Payment';
    }

    /**
     * Override index to add verify and reject actions.
     */
    public function index(Request $request): void
    {
        $action = (string) $request->get('action', 'list');

        match ($action) {
            'new'    => $this->create($request),
            'edit'   => $this->edit($request),
            'delete' => $this->handleDelete($request),
            'verify' => $this->handleVerify($request),
            'reject' => $this->handleReject($request),
            default  => $this->listItems($request),
        };
    }

    protected function listItems(Request $request): void
    {
        $listTable = new PaymentListTable($this->repository);
        $listTable->process_bulk_action();
        $listTable->prepare_items();

        $this->render('admin/payments/list', [
            'pageTitle' => __('Payments', 'cosiana-rental'),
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

        $this->render('admin/payments/form', [
            'pageTitle'   => __('Add New Payment', 'cosiana-rental'),
            'item'        => null,
            'isEdit'      => false,
            'errors'      => [],
            'formAction'  => admin_url('admin.php?page=' . $this->getSlug() . '&action=new'),
            'nonceAction' => $this->getNonceAction(),
            'label'       => $this->getEntityLabel(),
            'invoices'    => $this->getInvoiceOptions(),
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

        $this->render('admin/payments/form', [
            'pageTitle'   => __('Edit Payment', 'cosiana-rental'),
            'item'        => $item,
            'isEdit'      => true,
            'errors'      => [],
            'formAction'  => admin_url('admin.php?page=' . $this->getSlug() . '&action=edit&id=' . $id),
            'nonceAction' => $this->getNonceAction(),
            'label'       => $this->getEntityLabel(),
            'invoices'    => $this->getInvoiceOptions(),
        ]);
    }

    protected function store(Request $request): void
    {
        $request->requireNonce($this->getNonceAction());
        $data = $request->only([
            'invoice_id',
            'amount',
            'method',
            'transaction_ref',
            'idempotency_key',
            'paid_at',
        ]);

        try {
            $this->useCase->create($data);
            $this->addNotice('success', __('Payment created successfully.', 'cosiana-rental'));
            $this->redirectToList();
        } catch (ValidationException $e) {
            $this->render('admin/payments/form', [
                'pageTitle'   => __('Add New Payment', 'cosiana-rental'),
                'item'        => $data,
                'isEdit'      => false,
                'errors'      => $this->flattenErrors($e->getErrors()),
                'formAction'  => admin_url('admin.php?page=' . $this->getSlug() . '&action=new'),
                'nonceAction' => $this->getNonceAction(),
                'label'       => $this->getEntityLabel(),
                'invoices'    => $this->getInvoiceOptions(),
            ]);
        }
    }

    protected function handleUpdate(Request $request): void
    {
        $id = (int) $request->input('id', '0');
        $request->requireNonce($this->getNonceAction());
        $data = $request->only([
            'invoice_id',
            'amount',
            'method',
            'transaction_ref',
            'idempotency_key',
            'paid_at',
        ]);

        try {
            $this->useCase->update($id, $data);
            $this->addNotice('success', __('Payment updated successfully.', 'cosiana-rental'));
            $this->redirectToEdit($id);
        } catch (ValidationException $e) {
            $item = $this->repository->findOrFail($id);

            $this->render('admin/payments/form', [
                'pageTitle'   => __('Edit Payment', 'cosiana-rental'),
                'item'        => array_merge($item, $data),
                'isEdit'      => true,
                'errors'      => $this->flattenErrors($e->getErrors()),
                'formAction'  => admin_url('admin.php?page=' . $this->getSlug() . '&action=edit&id=' . $id),
                'nonceAction' => $this->getNonceAction(),
                'label'       => $this->getEntityLabel(),
                'invoices'    => $this->getInvoiceOptions(),
            ]);
        }
    }

    protected function performDelete(int $id): void
    {
        $this->useCase->delete($id);
    }

    /**
     * Verify a pending payment.
     */
    private function handleVerify(Request $request): void
    {
        $id = (int) $request->get('id', '0');

        check_admin_referer('verify_payment_' . $id);

        try {
            $this->useCase->verify($id);
            $this->addNotice('success', __('Payment verified successfully.', 'cosiana-rental'));
        } catch (BusinessException $e) {
            $this->addNotice('error', $e->getMessage());
        }

        $this->redirectToList();
    }

    /**
     * Reject a pending payment.
     */
    private function handleReject(Request $request): void
    {
        $id = (int) $request->get('id', '0');

        check_admin_referer('reject_payment_' . $id);

        try {
            $this->useCase->reject($id);
            $this->addNotice('success', __('Payment rejected successfully.', 'cosiana-rental'));
        } catch (BusinessException $e) {
            $this->addNotice('error', $e->getMessage());
        }

        $this->redirectToList();
    }

    /**
     * Build invoice options for the dropdown.
     *
     * Only invoices that still require payment (pending / partial) are listed.
     *
     * @return array<int, string>
     */
    private function getInvoiceOptions(): array
    {
        $rows = $this->invoiceRepo->all([
            'orderby' => 'invoice_no',
            'order'   => 'ASC',
        ]);

        $options = [];
        foreach ($rows as $row) {
            $status = (string) ($row['status'] ?? '');
            if (!in_array($status, ['pending', 'partial'], true)) {
                continue;
            }
            $options[(int) $row['id']] = (string) $row['invoice_no'];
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
