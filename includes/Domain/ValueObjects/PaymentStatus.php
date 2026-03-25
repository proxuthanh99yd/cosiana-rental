<?php

declare(strict_types=1);

namespace Cosiana\Domain\ValueObjects;

enum PaymentStatus: string
{
    case Pending = 'pending';
    case Verified = 'verified';
    case Rejected = 'rejected';

    public function label(): string
    {
        return match ($this) {
            self::Pending => __('Pending', 'cosiana-rental'),
            self::Verified => __('Verified', 'cosiana-rental'),
            self::Rejected => __('Rejected', 'cosiana-rental'),
        };
    }

    public function canTransitionTo(PaymentStatus $target): bool
    {
        return match ($this) {
            self::Pending => in_array($target, [self::Verified, self::Rejected], true),
            self::Verified, self::Rejected => false,
        };
    }
}
