<?php

declare(strict_types=1);

namespace Cosiana\Admin\Controllers;

use Cosiana\Admin\ListTables\InvoiceListTable;
use Cosiana\Core\Exceptions\BusinessException;
use Cosiana\Core\Http\Request;
use Cosiana\Core\Validation\ValidationException;
use Cosiana\Repositories\ContractRepository;
use Cosiana\Repositories\InvoiceRepository;
use Cosiana\Services\InvoiceService;
use Cosiana\UseCases\InvoiceGenerator;
use Cosiana\UseCases\QuickPayManager;

class InvoiceController extends AbstractController
{
    public function __construct(
        private readonly InvoiceService $service,
        private readonly InvoiceGenerator $useCase,
        private readonly InvoiceRepository $repository,
        private readonly ContractRepository $contractRepo,
        private readonly QuickPayManager $quickPayManager,
    ) {
    }

    protected function getSlug(): string
    {
        return 'cosiana-rental-invoices';
    }

    protected function getNonceAction(): string
    {
        return 'cosiana_invoice';
    }

    protected function getEntityLabel(): string
    {
        return 'Invoice';
    }

    protected function listItems(Request $request): void
    {
        $listTable = new InvoiceListTable($this->repository);
        $listTable->process_bulk_action();
        $listTable->prepare_items();

        $this->render('admin/invoices/list', [
            'pageTitle' => __('Invoices', 'cosiana-rental'),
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

        $this->render('admin/invoices/form', [
            'pageTitle'   => __('Add New Invoice', 'cosiana-rental'),
            'item'        => null,
            'isEdit'      => false,
            'errors'      => [],
            'formAction'  => admin_url('admin.php?page=' . $this->getSlug() . '&action=new'),
            'nonceAction' => $this->getNonceAction(),
            'label'       => $this->getEntityLabel(),
            'contracts'   => $this->getContractOptions(),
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

        // Load contract info for read-only display
        $contract = $this->contractRepo->find((int) $item['contract_id']);

        $this->render('admin/invoices/form', [
            'pageTitle'   => __('Edit Invoice', 'cosiana-rental'),
            'item'        => $item,
            'isEdit'      => true,
            'errors'      => [],
            'formAction'  => admin_url('admin.php?page=' . $this->getSlug() . '&action=edit&id=' . $id),
            'nonceAction' => $this->getNonceAction(),
            'label'       => $this->getEntityLabel(),
            'contracts'   => $this->getContractOptions(),
            'contract'    => $contract,
        ]);
    }

    protected function store(Request $request): void
    {
        $request->requireNonce($this->getNonceAction());
        $data = $request->only(['contract_id', 'period_start', 'period_end', 'total_amount', 'due_date']);

        try {
            $this->useCase->create($data);
            $this->addNotice('success', __('Invoice created successfully.', 'cosiana-rental'));
            $this->redirectToList();
        } catch (ValidationException $e) {
            $this->render('admin/invoices/form', [
                'pageTitle'   => __('Add New Invoice', 'cosiana-rental'),
                'item'        => $data,
                'isEdit'      => false,
                'errors'      => $this->flattenErrors($e->getErrors()),
                'formAction'  => admin_url('admin.php?page=' . $this->getSlug() . '&action=new'),
                'nonceAction' => $this->getNonceAction(),
                'label'       => $this->getEntityLabel(),
                'contracts'   => $this->getContractOptions(),
            ]);
        }
    }

    protected function handleUpdate(Request $request): void
    {
        $id = (int) $request->input('id', '0');
        $request->requireNonce($this->getNonceAction());
        $data = $request->only(['total_amount', 'due_date', 'period_start', 'period_end']);

        try {
            $this->useCase->update($id, $data);
            $this->addNotice('success', __('Invoice updated successfully.', 'cosiana-rental'));
            $this->redirectToEdit($id);
        } catch (ValidationException $e) {
            $item = $this->repository->findOrFail($id);
            $contract = $this->contractRepo->find((int) $item['contract_id']);

            $this->render('admin/invoices/form', [
                'pageTitle'   => __('Edit Invoice', 'cosiana-rental'),
                'item'        => array_merge($item, $data),
                'isEdit'      => true,
                'errors'      => $this->flattenErrors($e->getErrors()),
                'formAction'  => admin_url('admin.php?page=' . $this->getSlug() . '&action=edit&id=' . $id),
                'nonceAction' => $this->getNonceAction(),
                'label'       => $this->getEntityLabel(),
                'contracts'   => $this->getContractOptions(),
                'contract'    => $contract,
            ]);
        }
    }

    protected function performDelete(int $id): void
    {
        $this->useCase->delete($id);
    }

    /**
     * Build contract options for the dropdown: id => "contract_no"
     * Only active contracts are listed.
     *
     * @return array<int, string>
     */
    private function getContractOptions(): array
    {
        $rows = $this->contractRepo->all([
            'where'   => ['status' => 'active'],
            'orderby' => 'contract_no',
            'order'   => 'ASC',
        ]);

        $options = [];
        foreach ($rows as $row) {
            $options[(int) $row['id']] = (string) $row['contract_no'];
        }

        return $options;
    }

    /**
     * AJAX: Quick Pay — create + verify payment in one step.
     */
    public function ajaxQuickPay(): void
    {
        check_ajax_referer('cosiana_quick_pay', '_nonce');

        if (!current_user_can('manage_options')) {
            wp_send_json_error(['message' => __('Permission denied.', 'cosiana-rental')], 403);
        }

        $invoiceId = (int) ($_POST['invoice_id'] ?? 0);
        $amount = (int) ($_POST['amount'] ?? 0);
        $method = sanitize_text_field($_POST['method'] ?? '');

        try {
            $result = $this->quickPayManager->handle([
                'invoice_id' => $invoiceId,
                'amount'     => $amount,
                'method'     => $method,
            ]);

            wp_send_json_success([
                'message'        => __('Payment recorded and verified.', 'cosiana-rental'),
                'payment_id'     => $result['payment_id'],
                'invoice_status' => $result['invoice_status'],
            ]);
        } catch (BusinessException $e) {
            wp_send_json_error(['message' => $e->getMessage()], 422);
        } catch (ValidationException $e) {
            $errors = $e->getErrors();
            $first = reset($errors);
            wp_send_json_error(['message' => is_array($first) ? ($first[0] ?? '') : (string) $first], 422);
        } catch (\Throwable $e) {
            wp_send_json_error(['message' => __('An unexpected error occurred.', 'cosiana-rental')], 500);
        }
    }

    /**
     * AJAX: Get invoice info for Quick Pay modal.
     */
    public function ajaxInvoiceInfo(): void
    {
        check_ajax_referer('cosiana_quick_pay', '_nonce');

        if (!current_user_can('manage_options')) {
            wp_send_json_error(['message' => __('Permission denied.', 'cosiana-rental')], 403);
        }

        $invoiceId = (int) ($_GET['invoice_id'] ?? 0);
        $invoice = $this->repository->find($invoiceId);

        if ($invoice === null) {
            wp_send_json_error(['message' => __('Invoice not found.', 'cosiana-rental')], 404);
        }

        $totalAmount = (int) $invoice['total_amount'];
        $paidAmount = (int) ($invoice['paid_amount'] ?? 0);
        $depositApplied = (int) ($invoice['deposit_applied_amount'] ?? 0);
        $remaining = $totalAmount - $paidAmount - $depositApplied;

        wp_send_json_success([
            'invoice_no'     => (string) $invoice['invoice_no'],
            'total_amount'   => $totalAmount,
            'paid_amount'    => $paidAmount,
            'deposit_applied' => $depositApplied,
            'remaining'      => max(0, $remaining),
            'status'         => (string) ($invoice['status'] ?? ''),
        ]);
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
