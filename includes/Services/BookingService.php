<?php

declare(strict_types=1);

namespace Cosiana\Services;

use Cosiana\Core\Validation\Rules\NumericRule;
use Cosiana\Core\Validation\Rules\RequiredRule;
use Cosiana\Core\Validation\Validator;
use Cosiana\Repositories\ContractRepository;

class BookingService
{
    public function __construct(
        private readonly ContractService $contractService,
        private readonly InvoiceService $invoiceService,
        private readonly ContractRepository $contractRepo,
        private readonly AuditLogService $audit,
    ) {
    }

    /**
     * Create a booking: contract (status=booking) + deposit invoice.
     *
     * Rent invoices are NOT created here — they are generated when the
     * deposit is fully paid (via PaymentVerifierManager).
     *
     * @param array<string, mixed> $data
     * @return array{contract_id: int, deposit_invoice_id: int}
     */
    public function createBooking(array $data): array
    {
        $validated = $this->validate($data);

        $unitId    = (int) $validated['unit_id'];
        $startDate = (string) $validated['start_date'];
        $endDate   = (string) $validated['end_date'];

        if ($this->contractRepo->hasOverlappingContract($unitId, $startDate, $endDate)) {
            throw new \InvalidArgumentException(
                __('This unit already has an active or pending booking during the selected period.', 'cosiana-rental')
            );
        }

        $rentAmount    = (int) $validated['rent_amount'];
        $depositAmount = (int) $validated['deposit_amount'];

        // 1. Create the contract (status = booking)
        $contractId = $this->contractService->create([
            'unit_id'        => $validated['unit_id'],
            'tenant_id'      => $validated['tenant_id'],
            'start_date'     => $validated['start_date'],
            'end_date'       => $validated['end_date'],
            'rent_amount'    => $rentAmount,
            'deposit_amount' => $depositAmount,
        ]);

        // 2. Create deposit invoice only
        $depositInvoiceId = $this->invoiceService->createDepositInvoice($contractId, $depositAmount);

        $this->audit->log('booking_created', 'contract', $contractId, null, [
            'deposit_invoice_id' => $depositInvoiceId,
            'deposit_amount'     => $depositAmount,
        ]);

        return [
            'contract_id'       => $contractId,
            'deposit_invoice_id' => $depositInvoiceId,
        ];
    }

    /**
     * Generate rent invoices for an active contract.
     *
     * Called by PaymentVerifierManager after deposit is fully paid.
     * Does NOT open its own transaction — must be called within caller's transaction.
     *
     * @return array<int, array{id: int, total_amount: int}> Created invoice records
     */
    public function generateRentInvoices(
        int $contractId,
        string $startDate,
        string $endDate,
        int $monthlyRent,
        int $paymentMonths,
    ): array {
        $periods = $this->calculateBillingPeriods($startDate, $endDate, $paymentMonths);
        $invoices = [];

        foreach ($periods as $period) {
            $totalAmount = $monthlyRent * $period['months'];

            if ($period['extra_days'] > 0 && $period['days_in_month'] > 0) {
                $totalAmount += (int) round($monthlyRent / $period['days_in_month'] * $period['extra_days']);
            }

            if ($totalAmount <= 0) {
                continue;
            }

            $invoiceId = $this->invoiceService->create([
                'contract_id'  => $contractId,
                'type'         => 'rent',
                'period_start' => $period['start'],
                'period_end'   => $period['end'],
                'total_amount' => $totalAmount,
                'due_date'     => $period['start'],
            ]);

            $invoices[] = [
                'id'           => $invoiceId,
                'total_amount' => $totalAmount,
            ];
        }

        return $invoices;
    }

    /**
     * Calculate billing periods aligned to calendar months.
     *
     * Partial months at start/end become separate pro-rata invoices.
     * Full calendar months are grouped by payment cycle.
     *
     * @return array<int, array{start: string, end: string, months: int, extra_days: int, days_in_month: int}>
     */
    private function calculateBillingPeriods(string $startDate, string $endDate, int $paymentMonths): array
    {
        $start = new \DateTimeImmutable($startDate);
        $end   = new \DateTimeImmutable($endDate);

        // Step 1: Split into calendar-month slices
        $slices = [];
        $cur    = $start;

        while ($cur <= $end) {
            $lastOfMonth  = $cur->modify('last day of this month');
            $sliceEnd     = ($lastOfMonth > $end) ? $end : $lastOfMonth;
            $firstOfMonth = $cur->modify('first day of this month');
            $isFull       = ($cur == $firstOfMonth && $sliceEnd == $lastOfMonth);
            $daysInMonth  = (int) $cur->format('t');
            $days         = (int) $cur->diff($sliceEnd)->days + 1;

            $slices[] = [
                'start'         => $cur,
                'end'           => $sliceEnd,
                'full'          => $isFull,
                'days'          => $days,
                'days_in_month' => $daysInMonth,
            ];

            $cur = $sliceEnd->modify('+1 day');
        }

        // Step 2: Group by pay cycle
        $periods = [];
        $i       = 0;
        $count   = \count($slices);

        while ($i < $count) {
            $s = $slices[$i];

            if (!$s['full']) {
                $periods[] = [
                    'start'         => $s['start']->format('Y-m-d'),
                    'end'           => $s['end']->format('Y-m-d'),
                    'months'        => 0,
                    'extra_days'    => $s['days'],
                    'days_in_month' => $s['days_in_month'],
                ];
                $i++;
                continue;
            }

            $groupStart = $s['start'];
            $groupEnd   = $s['end'];
            $mCount     = 1;

            while ($mCount < $paymentMonths && ($i + $mCount) < $count && $slices[$i + $mCount]['full']) {
                $groupEnd = $slices[$i + $mCount]['end'];
                $mCount++;
            }

            $periods[] = [
                'start'         => $groupStart->format('Y-m-d'),
                'end'           => $groupEnd->format('Y-m-d'),
                'months'        => $mCount,
                'extra_days'    => 0,
                'days_in_month' => 0,
            ];

            $i += $mCount;
        }

        return $periods;
    }

    /**
     * @param array<string, mixed> $data
     * @return array<string, mixed>
     */
    private function validate(array $data): array
    {
        $validator = new Validator([
            'unit_id'        => [new RequiredRule(), new NumericRule(min: 1)],
            'tenant_id'      => [new RequiredRule(), new NumericRule(min: 1)],
            'start_date'     => [new RequiredRule()],
            'end_date'       => [new RequiredRule()],
            'rent_amount'    => [new RequiredRule(), new NumericRule(min: 1)],
            'deposit_amount' => [new RequiredRule(), new NumericRule(min: 0)],
            'payment_months' => [new RequiredRule(), new NumericRule(min: 1)],
        ]);

        return $validator->validate($data);
    }
}
