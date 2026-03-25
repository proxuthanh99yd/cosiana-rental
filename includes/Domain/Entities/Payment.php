<?php

declare(strict_types=1);

namespace Cosiana\Domain\Entities;

use Cosiana\Core\Exceptions\PaymentAlreadyVerifiedException;
use Cosiana\Domain\ValueObjects\Money;
use Cosiana\Domain\ValueObjects\PaymentStatus;

class Payment
{
    private ?int $id;
    private int $invoiceId;
    private Money $amount;
    private string $method;
    private ?string $transactionRef;
    private ?string $idempotencyKey;
    private PaymentStatus $status;
    private ?\DateTimeImmutable $paidAt;
    private ?\DateTimeImmutable $verifiedAt;
    private ?int $verifiedBy;
    private ?\DateTimeImmutable $createdAt;

    public function __construct(
        int $invoiceId,
        Money $amount,
        string $method,
        ?string $transactionRef = null,
        ?string $idempotencyKey = null,
        PaymentStatus $status = PaymentStatus::Pending,
        ?\DateTimeImmutable $paidAt = null,
        ?\DateTimeImmutable $verifiedAt = null,
        ?int $verifiedBy = null,
        ?int $id = null,
        ?\DateTimeImmutable $createdAt = null
    ) {
        if ($invoiceId <= 0) {
            throw new \InvalidArgumentException('Invoice ID must be positive.');
        }
        if ($amount->isZero()) {
            throw new \InvalidArgumentException('Payment amount cannot be zero.');
        }
        if (!in_array($method, ['cash', 'bank_transfer'], true)) {
            throw new \InvalidArgumentException(sprintf('Invalid payment method: %s', $method));
        }

        $this->id = $id;
        $this->invoiceId = $invoiceId;
        $this->amount = $amount;
        $this->method = $method;
        $this->transactionRef = $transactionRef;
        $this->idempotencyKey = $idempotencyKey;
        $this->status = $status;
        $this->paidAt = $paidAt;
        $this->verifiedAt = $verifiedAt;
        $this->verifiedBy = $verifiedBy;
        $this->createdAt = $createdAt;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getInvoiceId(): int
    {
        return $this->invoiceId;
    }

    public function getAmount(): Money
    {
        return $this->amount;
    }

    public function getMethod(): string
    {
        return $this->method;
    }

    public function getTransactionRef(): ?string
    {
        return $this->transactionRef;
    }

    public function getIdempotencyKey(): ?string
    {
        return $this->idempotencyKey;
    }

    public function getStatus(): PaymentStatus
    {
        return $this->status;
    }

    public function getPaidAt(): ?\DateTimeImmutable
    {
        return $this->paidAt;
    }

    public function getVerifiedAt(): ?\DateTimeImmutable
    {
        return $this->verifiedAt;
    }

    public function getVerifiedBy(): ?int
    {
        return $this->verifiedBy;
    }

    public function getCreatedAt(): ?\DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function verify(int $userId): void
    {
        if ($this->status === PaymentStatus::Verified) {
            throw new PaymentAlreadyVerifiedException($this->id ?? 0);
        }
        if (!$this->status->canTransitionTo(PaymentStatus::Verified)) {
            throw new \LogicException('Payment cannot be verified from current status.');
        }
        $this->status = PaymentStatus::Verified;
        $this->verifiedBy = $userId;
        $this->verifiedAt = new \DateTimeImmutable();
    }

    public function reject(int $userId, string $reason): void
    {
        if (!$this->status->canTransitionTo(PaymentStatus::Rejected)) {
            throw new \LogicException('Payment cannot be rejected from current status.');
        }
        $this->status = PaymentStatus::Rejected;
        $this->verifiedBy = $userId;
        $this->verifiedAt = new \DateTimeImmutable();
    }

    public function isPending(): bool
    {
        return $this->status === PaymentStatus::Pending;
    }
}
