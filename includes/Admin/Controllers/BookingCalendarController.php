<?php

declare(strict_types=1);

namespace Cosiana\Admin\Controllers;

use Cosiana\Core\Http\Request;
use Cosiana\Core\Validation\ValidationException;
use Cosiana\Repositories\ContractRepository;
use Cosiana\Repositories\InvoiceRepository;
use Cosiana\Repositories\PropertyRepository;
use Cosiana\Repositories\TenantRepository;
use Cosiana\Repositories\UnitRepository;
use Cosiana\Services\TenantService;
use Cosiana\UseCases\BookingManager;

class BookingCalendarController extends AbstractController
{
    public function __construct(
        private readonly BookingManager $bookingManager,
        private readonly UnitRepository $unitRepo,
        private readonly ContractRepository $contractRepo,
        private readonly PropertyRepository $propertyRepo,
        private readonly TenantRepository $tenantRepo,
        private readonly InvoiceRepository $invoiceRepo,
        private readonly TenantService $tenantService,
    ) {
    }

    protected function getSlug(): string
    {
        return 'cosiana-rental-booking';
    }

    protected function getNonceAction(): string
    {
        return 'cosiana_booking';
    }

    protected function getEntityLabel(): string
    {
        return 'Booking';
    }

    public function index(Request $request): void
    {
        $action = (string) $request->get('action', 'calendar');

        match ($action) {
            'store' => $this->store($request),
            default => $this->showCalendar($request),
        };
    }

    /**
     * Show the booking calendar page.
     */
    private function showCalendar(Request $request): void
    {
        $properties = $this->propertyRepo->all(['orderby' => 'name', 'order' => 'ASC']);
        $selectedPropertyId = (int) $request->get('property_id', '0');

        if ($selectedPropertyId === 0 && !empty($properties)) {
            $selectedPropertyId = (int) $properties[0]['id'];
        }

        $this->render('admin/booking/calendar', [
            'pageTitle'          => __('Booking Calendar', 'cosiana-rental'),
            'properties'         => $properties,
            'selectedPropertyId' => $selectedPropertyId,
            'slug'               => $this->getSlug(),
        ]);
    }

    protected function store(Request $request): void
    {
        $request->requireNonce($this->getNonceAction());

        $data = $request->only([
            'unit_id', 'tenant_id', 'start_date', 'end_date',
            'rent_amount', 'deposit_amount', 'payment_months', 'notes',
        ]);

        try {
            $result = $this->bookingManager->create($data);

            $this->addNotice('success', sprintf(
                __('Booking created. Deposit invoice generated — contract will activate when deposit is fully paid.', 'cosiana-rental'),
            ));

            $this->redirect(admin_url(sprintf(
                'admin.php?page=%s&property_id=%s',
                $this->getSlug(),
                (string) $request->input('property_id', ''),
            )));
        } catch (ValidationException $e) {
            $errors = [];
            foreach ($e->getErrors() as $field => $messages) {
                $errors[$field] = $messages[0] ?? '';
            }
            $this->addNotice('error', implode(' ', $errors));
            $this->redirect(admin_url(sprintf(
                'admin.php?page=%s&property_id=%s',
                $this->getSlug(),
                (string) $request->input('property_id', ''),
            )));
        } catch (\Exception $e) {
            $this->addNotice('error', $e->getMessage());
            $this->redirect(admin_url(sprintf(
                'admin.php?page=%s&property_id=%s',
                $this->getSlug(),
                (string) $request->input('property_id', ''),
            )));
        }
    }

    // ── AJAX Handlers ──────────────────────────────────────────

    /**
     * AJAX: Get calendar data (units + occupancy) for a property and month.
     */
    public function ajaxCalendarData(): void
    {
        check_ajax_referer('cosiana_calendar_nonce', 'nonce');

        $propertyId = (int) ($_GET['property_id'] ?? 0);

        if ($propertyId === 0) {
            wp_send_json_error(['message' => 'Property ID is required.']);
        }

        // Support explicit date range (multi-month / custom) or single month
        $rangeStart = sanitize_text_field($_GET['start_date'] ?? '');
        $rangeEnd   = sanitize_text_field($_GET['end_date'] ?? '');

        if ($rangeStart !== '' && $rangeEnd !== '') {
            $startDate = $rangeStart;
            $endDate   = $rangeEnd;
        } else {
            $year  = (int) ($_GET['year'] ?? date('Y'));
            $month = (int) ($_GET['month'] ?? date('n'));
            $startDate = sprintf('%04d-%02d-01', $year, $month);
            $endDate   = date('Y-m-t', strtotime($startDate));
        }

        $units = $this->unitRepo->findByPropertyId($propertyId);

        // Dashboard calendar may request expired contracts too
        $includeExpired = (bool) ($_GET['include_expired'] ?? false);
        $statuses = $includeExpired
            ? ['booking', 'active', 'expired']
            : ['booking', 'active'];

        $contracts = $this->contractRepo->findByPropertyAndDateRange(
            $propertyId,
            $startDate,
            $endDate,
            $statuses,
        );

        wp_send_json_success([
            'units'      => $units,
            'occupancy'  => $contracts,
            'startDate'  => $startDate,
            'endDate'    => $endDate,
        ]);
    }

    /**
     * AJAX: Search tenants by name or phone.
     */
    public function ajaxSearchTenants(): void
    {
        check_ajax_referer('cosiana_calendar_nonce', 'nonce');

        $keyword = sanitize_text_field($_GET['keyword'] ?? '');

        $tenants = $this->tenantRepo->searchByNameOrPhone($keyword);

        $result = array_map(fn(array $t) => [
            'id'    => (int) $t['id'],
            'name'  => $t['name'],
            'phone' => $t['phone'] ?? '',
            'email' => $t['email'] ?? '',
        ], $tenants);

        wp_send_json_success($result);
    }

    /**
     * AJAX: Get unit info with room type details.
     */
    public function ajaxUnitInfo(): void
    {
        check_ajax_referer('cosiana_calendar_nonce', 'nonce');

        $unitId = (int) ($_GET['unit_id'] ?? 0);

        if ($unitId === 0) {
            wp_send_json_error(['message' => 'Unit ID is required.']);
        }

        $unit = $this->unitRepo->find($unitId);
        if ($unit === null) {
            wp_send_json_error(['message' => 'Unit not found.']);
        }

        wp_send_json_success($unit);
    }

    /**
     * AJAX: Get full contract detail with tenant, unit, and invoices.
     */
    public function ajaxContractDetail(): void
    {
        check_ajax_referer('cosiana_calendar_nonce', 'nonce');

        $contractId = (int) ($_GET['contract_id'] ?? 0);

        if ($contractId === 0) {
            wp_send_json_error(['message' => 'Contract ID is required.']);
        }

        $contract = $this->contractRepo->find($contractId);
        if ($contract === null) {
            wp_send_json_error(['message' => 'Contract not found.']);
        }

        $tenant = $this->tenantRepo->find((int) $contract['tenant_id']);
        $unit   = $this->unitRepo->find((int) $contract['unit_id']);

        $invoices = $this->invoiceRepo->findByContractId($contractId);

        wp_send_json_success([
            'contract' => [
                'id'              => (int) $contract['id'],
                'contract_no'     => $contract['contract_no'] ?? '',
                'status'          => $contract['status'] ?? '',
                'start_date'      => $contract['start_date'] ?? '',
                'end_date'        => $contract['end_date'] ?? '',
                'rent_amount'     => (int) ($contract['rent_amount'] ?? 0),
                'deposit_amount'  => (int) ($contract['deposit_amount'] ?? 0),
                'payment_months'  => (int) ($contract['payment_months'] ?? 1),
                'created_at'      => $contract['created_at'] ?? '',
            ],
            'tenant' => $tenant ? [
                'id'    => (int) $tenant['id'],
                'name'  => $tenant['name'] ?? '',
                'phone' => $tenant['phone'] ?? '',
                'email' => $tenant['email'] ?? '',
            ] : null,
            'unit' => $unit ? [
                'id'             => (int) $unit['id'],
                'code'           => $unit['code'] ?? '',
                'room_type_name' => $unit['room_type_name'] ?? '',
            ] : null,
            'invoices' => array_map(function (array $inv) {
                return [
                    'id'         => (int) $inv['id'],
                    'invoice_no' => $inv['invoice_no'] ?? '',
                    'status'     => $inv['status'] ?? '',
                    'amount'     => (int) ($inv['total_amount'] ?? 0),
                    'due_date'   => $inv['due_date'] ?? '',
                    'start_date' => $inv['start_date'] ?? '',
                    'end_date'   => $inv['end_date'] ?? '',
                ];
            }, $invoices),
        ]);
    }

    // ── Not used for calendar (required by abstract) ────────

    protected function listItems(Request $request): void
    {
        $this->showCalendar($request);
    }

    protected function create(Request $request): void
    {
        $this->showCalendar($request);
    }

    protected function edit(Request $request): void
    {
        $this->showCalendar($request);
    }

    protected function handleUpdate(Request $request): void
    {
        $this->showCalendar($request);
    }

    protected function performDelete(int $id): void
    {
    }

    /**
     * AJAX: Create a new tenant inline from the booking form.
     */
    public function ajaxCreateTenant(): void
    {
        check_ajax_referer('cosiana_calendar_nonce', 'nonce');

        $name  = sanitize_text_field($_POST['name'] ?? '');
        $phone = sanitize_text_field($_POST['phone'] ?? '');
        $email = sanitize_email($_POST['email'] ?? '');

        if ($name === '') {
            wp_send_json_error(['message' => __('Tenant name is required.', 'cosiana-rental')]);
        }

        try {
            $tenantId = $this->tenantService->create([
                'name'  => $name,
                'phone' => $phone,
                'email' => $email,
            ]);

            wp_send_json_success([
                'id'    => $tenantId,
                'name'  => $name,
                'phone' => $phone,
                'email' => $email,
            ]);
        } catch (ValidationException $e) {
            $errors = [];
            foreach ($e->getErrors() as $field => $messages) {
                $errors[] = $messages[0] ?? '';
            }
            wp_send_json_error(['message' => implode(' ', $errors)]);
        } catch (\Exception $e) {
            wp_send_json_error(['message' => $e->getMessage()]);
        }
    }
}
