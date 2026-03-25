<?php

declare(strict_types=1);

namespace Cosiana\Core\Exceptions;

use RuntimeException;
use Throwable;

class BusinessException extends RuntimeException
{
    public function __construct(
        string $message,
        protected readonly string $errorCode = 'BUSINESS_ERROR',
        int $httpStatus = 400,
        ?Throwable $previous = null,
    ) {
        parent::__construct($message, $httpStatus, $previous);
    }

    public function getErrorCode(): string
    {
        return $this->errorCode;
    }

    /**
     * @return array{error_code: string, message: string}
     */
    public function toArray(): array
    {
        return [
            'error_code' => $this->errorCode,
            'message'    => $this->getMessage(),
        ];
    }
}
