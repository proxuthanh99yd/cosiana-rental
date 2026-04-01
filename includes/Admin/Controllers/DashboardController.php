<?php

declare(strict_types=1);

namespace Cosiana\Admin\Controllers;

use Cosiana\Core\Http\Request;
use Cosiana\Repositories\ContractRepository;
use Cosiana\Repositories\InvoiceRepository;
use Cosiana\Repositories\PaymentRepository;
use Cosiana\Repositories\PropertyRepository;
use Cosiana\Repositories\UnitRepository;

class DashboardController
{
    public function __construct(
        private readonly UnitRepository $unitRepo,
        private readonly ContractRepository $contractRepo,
        private readonly InvoiceRepository $invoiceRepo,
        private readonly PaymentRepository $paymentRepo,
        private readonly PropertyRepository $propertyRepo,
    ) {
    }

    public function index(Request $request): void
    {
        $propertyId = $request->get('property_id', '');

        $unitWhere = [];
        if ($propertyId !== '') {
            $unitWhere['property_id'] = $propertyId;
        }

        $unitStats = $this->getUnitStats($propertyId !== '' ? (int) $propertyId : null);
        $revenueStats = $this->getRevenueStats();
        $paymentStats = $this->getPaymentStats();
        $invoiceAlerts = $this->getInvoiceAlerts();
        $expiringContracts = $this->contractRepo->findExpiringWithin(30);
        $properties = $this->propertyRepo->all(['orderby' => 'name', 'order' => 'ASC']);

        $this->render('admin/dashboard', [
            'pageTitle'          => __('Cosiana Rental ERP', 'cosiana-rental'),
            'unitStats'          => $unitStats,
            'revenueStats'       => $revenueStats,
            'paymentStats'       => $paymentStats,
            'invoiceAlerts'      => $invoiceAlerts,
            'expiringContracts'  => $expiringContracts,
            'properties'         => $properties,
            'currentPropertyId'  => $propertyId,
        ]);
    }

    /**
     * @return array{total: int}
     */
    private function getUnitStats(?int $propertyId): array
    {
        if ($propertyId !== null) {
            $units = $this->getUnitsByProperty($propertyId);
            return ['total' => count($units)];
        }

        return [
            'total' => $this->unitRepo->count(),
        ];
    }

    /**
     * Get units filtered by property via room_types join.
     *
     * @return array<int, array<string, mixed>>
     */
    private function getUnitsByProperty(int $propertyId): array
    {
        /** @var \wpdb $wpdb */
        $wpdb = $this->unitRepo->getWpdb();

        $unitsTable = $wpdb->prefix . 'cosiana_units';
        $roomTypesTable = $wpdb->prefix . 'cosiana_room_types';

        $query = $wpdb->prepare(
            "SELECT u.* FROM {$unitsTable} u
             INNER JOIN {$roomTypesTable} rt ON u.room_type_id = rt.id
             WHERE rt.property_id = %d AND u.deleted_at IS NULL",
            $propertyId,
        );

        $results = $wpdb->get_results($query, ARRAY_A);

        return is_array($results) ? $results : [];
    }

    /**
     * @return array{current_month: int, previous_month: int}
     */
    private function getRevenueStats(): array
    {
        $currentMonth = wp_date('Y-m');
        $previousMonth = wp_date('Y-m', strtotime('-1 month'));

        return [
            'current_month'  => $this->paymentRepo->sumVerifiedByMonth($currentMonth),
            'previous_month' => $this->paymentRepo->sumVerifiedByMonth($previousMonth),
        ];
    }

    /**
     * @return array{pending: int, rejected: int}
     */
    private function getPaymentStats(): array
    {
        return [
            'pending'  => $this->paymentRepo->count(['status' => 'pending']),
            'rejected' => $this->paymentRepo->count(['status' => 'rejected']),
        ];
    }

    /**
     * Get invoice alerts for dashboard: overdue count + upcoming due invoices.
     *
     * @return array{overdue: int, upcoming: array<int, array<string, mixed>>}
     */
    private function getInvoiceAlerts(): array
    {
        return [
            'overdue'  => $this->invoiceRepo->countOverdue(),
            'upcoming' => $this->invoiceRepo->findDueWithinDays(7),
        ];
    }

    /** @param array<string, mixed> $data */
    private function render(string $template, array $data = []): void
    {
        extract($data, EXTR_SKIP);
        include COSIANA_RENTAL_DIR . 'templates/' . $template . '.php';
    }
}
