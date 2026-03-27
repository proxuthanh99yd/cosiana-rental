<?php

declare(strict_types=1);

namespace Cosiana\Domain\Entities;

use Cosiana\Domain\ValueObjects\DateRange;
use Cosiana\Domain\ValueObjects\Money;

class Invoice
{
    private ?int $id;
    private int $contractId;
    private string $invoiceNo;
    private string $type;
    private DateRange $billingPeriod;
    private Money $totalAmount;
    private Money $paidAmount;
    private Money $depositAppliedAmount;
    private \DateTimeImmutable $dueDate;
    private string $status;
    private ?\DateTimeImmutable $createdAt;
    private ?\DateTimeImmutable $updatedAt;

    public function __construct(
        int $contractId,
        string $invoiceNo,
        string $type,
        DateRange $billingPeriod,
        Money $totalAmount,
        \DateTimeImmutable $dueDate,
        ?Money $paidAmount = null,
        ?Money $depositAppliedAmount = null,
        string $status = 'pending',
        ?int $id = null,
        ?\DateTimeImmutable $createdAt = null,
        ?\DateTimeImmutable $updatedAt = null
    ) {
        if ($contractId <= 0) {
            throw new \InvalidArgumentException('Contract ID must be positive.');
        }
        if (!in_array($type, ['deposit', 'rent', 'adjustment'], true)) {
            throw new \InvalidArgumentException(sprintf('Invalid invoice type: %s', $type));
        }
        if ($totalAmount->isZero()) {
            throw new \InvalidArgumentException('Invoice total amount cannot be zero.');
        }
        if (!in_array($status, ['pending', 'partial', 'paid', 'overdue'], true)) {
            throw new \InvalidArgumentException(sprintf('Invalid invoice status: %s', $status));
        }

        $this->id = $id;
        $this->contractId = $contractId;
        $this->invoiceNo = $invoiceNo;
        $this->type = $type;
        $this->billingPeriod = $billingPeriod;
        $this->totalAmount = $totalAmount;
        $this->paidAmount = $paidAmount ?? Money::zero();
        $this->depositAppliedAmount = $depositAppliedAmount ?? Money::zero();
        $this->dueDate = $dueDate;
        $this->status = $status;
        $this->createdAt = $createdAt;
        $this->updatedAt = $updatedAt;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getContractId(): int
    {
        return $this->contractId;
    }

    public function getInvoiceNo(): string
    {
        return $this->invoiceNo;
    }

    public function getType(): string
    {
        return $this->type;
    }

    public function getBillingPeriod(): DateRange
    {
        return $this->billingPeriod;
    }

    public function getTotalAmount(): Money
    {
        return $this->totalAmount;
    }

    public function getPaidAmount(): Money
    {
        return $this->paidAmount;
    }

    public function getDueDate(): \DateTimeImmutable
    {
        return $this->dueDate;
    }

    public function getStatus(): string
    {
        return $this->status;
    }

    public function getDepositAppliedAmount(): Money
    {
        return $this->depositAppliedAmount;
    }

    public function isDeposit(): bool
    {
        return $this->type === 'deposit';
    }

    public function isFullyPaid(): bool
    {
        return $this->paidAmount->greaterThan($this->totalAmount)
            || $this->paidAmount->equals($this->totalAmount);
    }

    public function getCreatedAt(): ?\DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function getUpdatedAt(): ?\DateTimeImmutable
    {
        return $this->updatedAt;
    }

    public function recordPayment(Money $payment): void
    {
        $this->paidAmount = $this->paidAmount->add($payment);
        if ($this->paidAmount->greaterThan($this->totalAmount) || $this->paidAmount->equals($this->totalAmount)) {
            $this->status = 'paid';
        } else {
            $this->status = 'partial';
        }
        $this->updatedAt = new \DateTimeImmutable();
    }

    public function getBalanceDue(): Money
    {
        return $this->totalAmount->subtract($this->paidAmount);
    }

    public function isOverdue(): bool
    {
        return $this->status !== 'paid'
            && new \DateTimeImmutable() > $this->dueDate;
    }

    public function markOverdue(): void
    {
        if ($this->status === 'paid') {
            throw new \LogicException('Cannot mark a paid invoice as overdue.');
        }
        $this->status = 'overdue';
        $this->updatedAt = new \DateTimeImmutable();
    }
}
