<?php

declare(strict_types=1);

namespace Cosiana\Core\Validation;

use Cosiana\Core\Exceptions\BusinessException;

class ValidationException extends BusinessException
{
    /** @var array<string, string[]> */
    private array $errors;

    /**
     * @param array<string, string[]> $errors
     */
    public function __construct(array $errors)
    {
        $this->errors = $errors;
        $firstMessage = reset($errors);
        $message = is_array($firstMessage) ? ($firstMessage[0] ?? 'Validation failed.') : 'Validation failed.';
        parent::__construct($message, 'VALIDATION_ERROR', 422);
    }

    /**
     * @return array<string, string[]>
     */
    public function getErrors(): array
    {
        return $this->errors;
    }

    public function toArray(): array
    {
        return [
            'error_code' => $this->getErrorCode(),
            'message'    => $this->getMessage(),
            'errors'     => $this->errors,
        ];
    }
}
