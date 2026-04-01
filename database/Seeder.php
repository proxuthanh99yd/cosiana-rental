<?php

declare(strict_types=1);

namespace Cosiana\Database;

use Cosiana\Core\Container;
use Cosiana\Repositories\ContractRepository;
use Cosiana\Repositories\InvoiceRepository;
use Cosiana\Repositories\TransferRepository;
use Cosiana\Services\InvoiceService;
use Cosiana\Services\PaymentService;
use Cosiana\Services\PropertyService;
use Cosiana\Services\RoomTypeService;
use Cosiana\Services\TenantService;
use Cosiana\Services\UnitService;
use Cosiana\UseCases\ContractLifecycleManager;
use Cosiana\UseCases\PaymentVerifierManager;

/**
 * Seeds sample data for development/testing.
 *
 * Uses the Services layer so auto-numbering, encryption, ledger entries,
 * audit logs and unit status transitions all work correctly.
 *
 * Access via: admin.php?page=cosiana-rental-seed  (WP_DEBUG only)
 */
class Seeder
{
    private PropertyService $propertyService;
    private RoomTypeService $roomTypeService;
    private UnitService $unitService;
    private TenantService $tenantService;
    private ContractLifecycleManager $contractManager;
    private InvoiceService $invoiceService;
    private PaymentService $paymentService;
    private PaymentVerifierManager $paymentVerifier;
    private ContractRepository $contractRepo;
    private InvoiceRepository $invoiceRepo;
    private TransferRepository $transferRepo;
    private \wpdb $wpdb;
    private string $prefix;

    /** @var array<string, int> Counts of seeded records */
    private array $counts = [];

    public function __construct(Container $container)
    {
        $this->propertyService = $container->make(PropertyService::class);
        $this->roomTypeService = $container->make(RoomTypeService::class);
        $this->unitService     = $container->make(UnitService::class);
        $this->tenantService   = $container->make(TenantService::class);
        $this->contractManager = $container->make(ContractLifecycleManager::class);
        $this->invoiceService  = $container->make(InvoiceService::class);
        $this->paymentService  = $container->make(PaymentService::class);
        $this->paymentVerifier = $container->make(PaymentVerifierManager::class);
        $this->contractRepo    = $container->make(ContractRepository::class);
        $this->invoiceRepo     = $container->make(InvoiceRepository::class);
        $this->transferRepo    = $container->make(TransferRepository::class);
        $this->wpdb            = $container->make('wpdb');

        $dbConfig = require dirname(__DIR__, 1) . '/config/database.php';
        $this->prefix = $this->wpdb->prefix . $dbConfig['prefix'];
    }

    public function isSeeded(): bool
    {
        return (bool) get_option('cosiana_rental_seeded', false);
    }

    /**
     * Seed all sample data.
     *
     * @return array<string, int> Summary counts.
     */
    public function run(): array
    {
        if ($this->isSeeded()) {
            return ['error' => 1];
        }

        $propertyIds  = $this->seedProperties();
        $roomTypeIds  = $this->seedRoomTypes($propertyIds);
        $unitIds      = $this->seedUnits($roomTypeIds);
        $tenantIds    = $this->seedTenants();
        $contractIds  = $this->seedContracts($unitIds, $tenantIds);
        $invoiceIds   = $this->seedInvoices($contractIds);
        $this->seedPayments($invoiceIds);
        $this->seedTransfers($contractIds, $unitIds);
        $this->setTerminatedAndExpired($contractIds, $unitIds);

        update_option('cosiana_rental_seeded', true);

        return $this->counts;
    }

    /**
     * Delete all plugin data.
     *
     * @return array<string, int> Summary of deleted rows.
     */
    public function clear(): array
    {
        $tables = [
            'audit_logs', 'ledger', 'availability', 'transfers',
            'payments', 'invoices', 'contracts', 'reservations',
            'tenants', 'units', 'room_types', 'properties',
        ];

        $result = [];
        foreach ($tables as $table) {
            $fullTable = $this->prefix . $table;
            // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
            $count = (int) $this->wpdb->get_var("SELECT COUNT(*) FROM {$fullTable}");
            // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
            $this->wpdb->query("DELETE FROM {$fullTable}");
            // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
            $this->wpdb->query("ALTER TABLE {$fullTable} AUTO_INCREMENT = 1");
            $result[$table] = $count;
        }

        delete_option('cosiana_rental_seeded');

        return $result;
    }

    // ──────────────────────────────────────────────
    // Private seed methods
    // ──────────────────────────────────────────────

    /**
     * @return array<string, int> name => id
     */
    private function seedProperties(): array
    {
        $data = [
            ['name' => 'Cosiana Tower A', 'address' => '123 Nguyễn Huệ, Quận 1, TP.HCM'],
            ['name' => 'Cosiana Tower B', 'address' => '456 Lê Lợi, Quận 1, TP.HCM'],
        ];

        $ids = [];
        foreach ($data as $item) {
            $ids[$item['name']] = $this->propertyService->create($item);
        }

        $this->counts['properties'] = count($ids);
        return $ids;
    }

    /**
     * @param array<string, int> $propertyIds
     * @return array<string, int> name => id
     */
    private function seedRoomTypes(array $propertyIds): array
    {
        $data = [
            ['name' => 'Studio',    'property_id' => $propertyIds['Cosiana Tower A'], 'base_price' => 5000000],
            ['name' => '1 Bedroom', 'property_id' => $propertyIds['Cosiana Tower A'], 'base_price' => 8000000],
            ['name' => '2 Bedroom', 'property_id' => $propertyIds['Cosiana Tower B'], 'base_price' => 12000000],
            ['name' => 'Penthouse', 'property_id' => $propertyIds['Cosiana Tower B'], 'base_price' => 25000000],
        ];

        $ids = [];
        foreach ($data as $item) {
            $ids[$item['name']] = $this->roomTypeService->create($item);
        }

        $this->counts['room_types'] = count($ids);
        return $ids;
    }

    /**
     * @param array<string, int> $roomTypeIds
     * @return array<string, int> code => id
     */
    private function seedUnits(array $roomTypeIds): array
    {
        $units = [
            // Tower A — Studio
            ['code' => 'A101', 'room_type_id' => $roomTypeIds['Studio']],
            ['code' => 'A102', 'room_type_id' => $roomTypeIds['Studio']],
            ['code' => 'A103', 'room_type_id' => $roomTypeIds['Studio']],
            // Tower A — 1 Bedroom
            ['code' => 'A201', 'room_type_id' => $roomTypeIds['1 Bedroom']],
            ['code' => 'A202', 'room_type_id' => $roomTypeIds['1 Bedroom']],
            ['code' => 'A203', 'room_type_id' => $roomTypeIds['1 Bedroom']],
            // Tower B — 2 Bedroom
            ['code' => 'B101', 'room_type_id' => $roomTypeIds['2 Bedroom']],
            ['code' => 'B102', 'room_type_id' => $roomTypeIds['2 Bedroom']],
            ['code' => 'B103', 'room_type_id' => $roomTypeIds['2 Bedroom']],
            // Tower B — Penthouse
            ['code' => 'B201', 'room_type_id' => $roomTypeIds['Penthouse']],
            ['code' => 'B202', 'room_type_id' => $roomTypeIds['Penthouse']],
            ['code' => 'B203', 'room_type_id' => $roomTypeIds['Penthouse']],
        ];

        $ids = [];
        foreach ($units as $unit) {
            $ids[$unit['code']] = $this->unitService->create($unit);
        }

        $this->counts['units'] = count($ids);
        return $ids;
    }

    /**
     * @return array<string, int> name => id
     */
    private function seedTenants(): array
    {
        $tenants = [
            ['name' => 'Nguyễn Văn An',    'phone' => '0901234567', 'email' => 'an.nguyen@email.com',    'id_number' => '079201001001'],
            ['name' => 'Trần Thị Bình',    'phone' => '0912345678', 'email' => 'binh.tran@email.com',    'id_number' => '079201002002'],
            ['name' => 'Lê Hoàng Cường',   'phone' => '0923456789', 'email' => 'cuong.le@email.com',     'id_number' => '079201003003'],
            ['name' => 'Phạm Minh Dũng',   'phone' => '0934567890', 'email' => 'dung.pham@email.com',    'id_number' => '079201004004'],
            ['name' => 'Hoàng Thị Em',     'phone' => '0945678901', 'email' => 'em.hoang@email.com',     'id_number' => '079201005005'],
            ['name' => 'Vũ Đức Phong',     'phone' => '0956789012', 'email' => 'phong.vu@email.com',     'id_number' => '079201006006'],
            ['name' => 'Đặng Ngọc Quỳnh',  'phone' => '0967890123', 'email' => 'quynh.dang@email.com',   'id_number' => '079201007007'],
            ['name' => 'Bùi Thanh Sơn',    'phone' => '0978901234', 'email' => 'son.bui@email.com',      'id_number' => '079201008008'],
        ];

        $ids = [];
        foreach ($tenants as $t) {
            $ids[$t['name']] = $this->tenantService->create($t);
        }

        $this->counts['tenants'] = count($ids);
        return $ids;
    }

    /**
     * Create 10 contracts — all start as active (service enforces this).
     * Terminated/expired statuses applied later via raw update.
     *
     * @param array<string, int> $unitIds
     * @param array<string, int> $tenantIds
     * @return array<int, array{id: int, unit: string, rent: int, start: string, end: string, status: string}>
     */
    private function seedContracts(array $unitIds, array $tenantIds): array
    {
        $today = new \DateTimeImmutable('today');

        // Contract definitions: [tenant, unit, rent, deposit, start_offset, end_offset, target_status]
        $defs = [
            // 6 Active contracts
            ['Nguyễn Văn An',    'A101', 5500000,  5500000,  '-12 months', '+15 days',   'active'],   // #1 expiring soon
            ['Trần Thị Bình',    'A102', 5000000,  5000000,  '-6 months',  '+25 days',   'active'],   // #2 expiring soon
            ['Lê Hoàng Cường',   'A201', 8000000,  8000000,  '-8 months',  '+3 months',  'active'],   // #3 transfer target
            ['Phạm Minh Dũng',   'B201', 25000000, 25000000, '-10 months', '+6 months',  'active'],   // #4 transfer target (will move to B101)
            ['Hoàng Thị Em',     'B102', 12000000, 12000000, '-4 months',  '+8 months',  'active'],   // #5
            ['Vũ Đức Phong',     'B202', 26000000, 25000000, '-6 months',  '+6 months',  'active'],   // #6

            // 2 to-be-terminated (create active, then raw-update)
            ['Đặng Ngọc Quỳnh',  'A103', 5000000,  5000000,  '-12 months', '+6 months',  'terminated'], // #7
            ['Bùi Thanh Sơn',    'A202', 8000000,  8000000,  '-12 months', '+6 months',  'terminated'], // #8

            // 2 to-be-expired (create active, then raw-update)
            ['Nguyễn Văn An',    'B103', 12000000, 12000000, '-18 months', '+6 months',  'expired'],  // #9
            ['Trần Thị Bình',    'B203', 25000000, 25000000, '-15 months', '+6 months',  'expired'],  // #10
        ];

        $contracts = [];
        foreach ($defs as $i => $def) {
            [$tenantName, $unitCode, $rent, $deposit, $startOffset, $endOffset, $targetStatus] = $def;

            $start = $today->modify($startOffset);
            $end   = $today->modify($endOffset);

            $id = $this->contractManager->create([
                'unit_id'        => $unitIds[$unitCode],
                'tenant_id'      => $tenantIds[$tenantName],
                'rent_amount'    => $rent,
                'deposit_amount' => $deposit,
                'start_date'     => $start->format('Y-m-d'),
                'end_date'       => $end->format('Y-m-d'),
            ]);

            $contracts[$i + 1] = [
                'id'     => $id,
                'unit'   => $unitCode,
                'rent'   => $rent,
                'start'  => $start->format('Y-m-d'),
                'end'    => $end->format('Y-m-d'),
                'status' => $targetStatus,
            ];
        }

        $this->counts['contracts'] = count($contracts);
        return $contracts;
    }

    /**
     * Create invoices for each contract.
     * Active contracts: 3-4 monthly invoices (mix status).
     * To-be-terminated/expired: 2 invoices (all will be paid).
     *
     * @param array<int, array> $contracts
     * @return array<int, array{id: int, contract_idx: int, amount: int, target_status: string}>
     */
    private function seedInvoices(array $contracts): array
    {
        $invoices = [];
        $idx = 0;

        foreach ($contracts as $cIdx => $contract) {
            $isActive = $contract['status'] === 'active';
            $monthCount = $isActive ? 4 : 2;
            $start = new \DateTimeImmutable($contract['start']);

            for ($m = 0; $m < $monthCount; $m++) {
                $periodStart = $start->modify("+{$m} months");
                $periodEnd   = $periodStart->modify('+1 month -1 day');
                $dueDate     = $periodStart->modify('+5 days');

                // Determine target status for variety
                if (!$isActive) {
                    $targetStatus = 'paid';
                } else {
                    // Pattern: paid, paid, pending/overdue, pending/partial
                    $statusMap = ['paid', 'paid', 'pending', 'pending'];
                    $targetStatus = $statusMap[$m] ?? 'pending';

                    // Make some overdue (due_date in past + still pending)
                    if ($m === 2 && $cIdx <= 3) {
                        $targetStatus = 'overdue_pending'; // will be pending with past due_date
                    }
                    // Make one partial
                    if ($m === 3 && $cIdx === 1) {
                        $targetStatus = 'partial';
                    }
                }

                $invoiceId = $this->invoiceService->create([
                    'contract_id'  => $contract['id'],
                    'period_start' => $periodStart->format('Y-m-d'),
                    'period_end'   => $periodEnd->format('Y-m-d'),
                    'total_amount' => $contract['rent'],
                    'due_date'     => $dueDate->format('Y-m-d'),
                ]);

                $idx++;
                $invoices[$idx] = [
                    'id'            => $invoiceId,
                    'contract_idx'  => $cIdx,
                    'amount'        => $contract['rent'],
                    'target_status' => $targetStatus,
                ];
            }
        }

        $this->counts['invoices'] = count($invoices);
        return $invoices;
    }

    /**
     * Create payments and set invoice statuses.
     *
     * @param array<int, array> $invoices
     */
    private function seedPayments(array $invoices): void
    {
        $paymentCount = 0;

        foreach ($invoices as $inv) {
            $status = $inv['target_status'];

            if ($status === 'paid') {
                // Full payment — verified
                $paymentId = $this->paymentVerifier->create([
                    'invoice_id' => $inv['id'],
                    'amount'     => $inv['amount'],
                    'method'     => ($paymentCount % 2 === 0) ? 'bank_transfer' : 'cash',
                    'paid_at'    => wp_date('Y-m-d H:i:s'),
                ]);
                $this->paymentVerifier->verify($paymentId);
                $paymentCount++;

            } elseif ($status === 'partial') {
                // Partial payment — verified at 60%
                $partialAmount = (int) round($inv['amount'] * 0.6);
                $paymentId = $this->paymentVerifier->create([
                    'invoice_id' => $inv['id'],
                    'amount'     => $partialAmount,
                    'method'     => 'bank_transfer',
                    'paid_at'    => wp_date('Y-m-d H:i:s'),
                ]);
                $this->paymentVerifier->verify($paymentId);
                $paymentCount++;

            } elseif ($status === 'pending') {
                // Some pending invoices have a pending payment
                if ($paymentCount % 3 === 0) {
                    $this->paymentVerifier->create([
                        'invoice_id' => $inv['id'],
                        'amount'     => $inv['amount'],
                        'method'     => 'bank_transfer',
                    ]);
                    $paymentCount++;
                }

            } elseif ($status === 'overdue_pending') {
                // Overdue invoice: a rejected payment exists
                $paymentId = $this->paymentVerifier->create([
                    'invoice_id' => $inv['id'],
                    'amount'     => $inv['amount'],
                    'method'     => 'bank_transfer',
                ]);
                $this->paymentVerifier->reject($paymentId);
                $paymentCount++;
            }
        }

        $this->counts['payments'] = $paymentCount;
    }

    /**
     * Create transfer records by inserting directly (TransferService blocks backdating).
     * Then update the contract's current unit_id + rent_amount to reflect the final state.
     *
     * @param array<int, array> $contracts
     * @param array<string, int> $unitIds
     */
    private function seedTransfers(array $contracts, array $unitIds): void
    {
        $today = new \DateTimeImmutable('today');
        $transferCount = 0;
        $table = $this->prefix . 'transfers';

        // Contract #3 (Cường, A201): Transfer A201 → A202 (rent 8M → 8.5M)
        $c3 = $contracts[3];
        $this->wpdb->insert($table, [
            'contract_id'    => $c3['id'],
            'from_unit_id'   => $unitIds['A201'],
            'to_unit_id'     => $unitIds['A202'],
            'price_diff'     => 500000,
            'old_rent'       => 8000000,
            'new_rent'       => 8500000,
            'effective_date' => $today->modify('-2 months')->format('Y-m-d'),
            'created_at'     => $today->modify('-2 months')->format('Y-m-d H:i:s'),
        ]);
        $transferCount++;

        // Contract #3: Transfer back A202 → A201 (rent stays 8.5M)
        $this->wpdb->insert($table, [
            'contract_id'    => $c3['id'],
            'from_unit_id'   => $unitIds['A202'],
            'to_unit_id'     => $unitIds['A201'],
            'price_diff'     => 0,
            'old_rent'       => 8500000,
            'new_rent'       => 8500000,
            'effective_date' => $today->modify('-1 month')->format('Y-m-d'),
            'created_at'     => $today->modify('-1 month')->format('Y-m-d H:i:s'),
        ]);
        $transferCount++;

        // Update contract #3: final state is A201, rent 8.5M
        $this->contractRepo->update($c3['id'], [
            'rent_amount' => 8500000,
            'updated_at'  => wp_date('Y-m-d H:i:s'),
        ]);

        // Contract #4 (Dũng, B201): Transfer B201 → B101 (rent 25M → 13M)
        $c4 = $contracts[4];
        $this->wpdb->insert($table, [
            'contract_id'    => $c4['id'],
            'from_unit_id'   => $unitIds['B201'],
            'to_unit_id'     => $unitIds['B101'],
            'price_diff'     => -12000000,
            'old_rent'       => 25000000,
            'new_rent'       => 13000000,
            'effective_date' => $today->modify('-3 months')->format('Y-m-d'),
            'created_at'     => $today->modify('-3 months')->format('Y-m-d H:i:s'),
        ]);
        $transferCount++;

        // Update contract #4: final state is B101, rent 13M
        $this->contractRepo->update($c4['id'], [
            'unit_id'     => $unitIds['B101'],
            'rent_amount' => 13000000,
            'updated_at'  => wp_date('Y-m-d H:i:s'),
        ]);

        // Fix unit statuses for transfer results
        $unitTable = $this->prefix . 'units';
        // B201 released (contract #4 moved away), B101 now occupied
        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        $this->wpdb->update($unitTable, ['status' => 'available'], ['id' => $unitIds['B201']]);
        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        $this->wpdb->update($unitTable, ['status' => 'occupied'], ['id' => $unitIds['B101']]);
        // A202 stays available (contract #3 moved back to A201)

        $this->counts['transfers'] = $transferCount;
    }

    /**
     * Set contracts #7-8 as terminated and #9-10 as expired via raw update.
     * Also release their units.
     *
     * @param array<int, array> $contracts
     * @param array<string, int> $unitIds
     */
    private function setTerminatedAndExpired(array $contracts, array $unitIds): void
    {
        $contractTable = $this->prefix . 'contracts';
        $unitTable     = $this->prefix . 'units';
        $now           = wp_date('Y-m-d H:i:s');
        $today         = new \DateTimeImmutable('today');

        // Terminated contracts: #7 (A103), #8 (A202)
        foreach ([7, 8] as $idx) {
            $this->wpdb->update(
                $contractTable,
                [
                    'status'     => 'terminated',
                    'end_date'   => $today->modify('-2 months')->format('Y-m-d'),
                    'updated_at' => $now,
                ],
                ['id' => $contracts[$idx]['id']],
            );
            $this->wpdb->update(
                $unitTable,
                ['status' => 'available'],
                ['id' => $unitIds[$contracts[$idx]['unit']]],
            );
        }

        // Expired contracts: #9 (B103), #10 (B203)
        foreach ([9, 10] as $idx) {
            $endDate = $idx === 9
                ? $today->modify('-6 months')->format('Y-m-d')
                : $today->modify('-3 months')->format('Y-m-d');

            $this->wpdb->update(
                $contractTable,
                [
                    'status'     => 'expired',
                    'end_date'   => $endDate,
                    'updated_at' => $now,
                ],
                ['id' => $contracts[$idx]['id']],
            );
            $this->wpdb->update(
                $unitTable,
                ['status' => 'available'],
                ['id' => $unitIds[$contracts[$idx]['unit']]],
            );
        }
    }
}
