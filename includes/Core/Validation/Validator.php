<?php

declare(strict_types=1);

namespace Cosiana\Core\Validation;

use Cosiana\Core\Validation\Rules\RuleInterface;

class Validator
{
    /** @var array<string, RuleInterface[]> */
    private array $rules;

    /** @var array<string, string[]> */
    private array $errors = [];

    /**
     * @param array<string, RuleInterface[]> $rules field => [rule1, rule2, ...]
     */
    public function __construct(array $rules)
    {
        $this->rules = $rules;
    }

    /**
     * @param array<string, mixed> $data
     * @return array<string, mixed>
     * @throws ValidationException
     */
    public function validate(array $data): array
    {
        $this->errors = [];

        foreach ($this->rules as $field => $fieldRules) {
            $value = $data[$field] ?? null;
            foreach ($fieldRules as $rule) {
                if (!$rule->passes($field, $value, $data)) {
                    $this->errors[$field][] = $rule->message($field);
                }
            }
        }

        if (!empty($this->errors)) {
            throw new ValidationException($this->errors);
        }

        return array_intersect_key($data, $this->rules);
    }

    /**
     * @param array<string, mixed> $data
     */
    public function fails(array $data): bool
    {
        try {
            $this->validate($data);
            return false;
        } catch (ValidationException) {
            return true;
        }
    }

    /**
     * @return array<string, string[]>
     */
    public function getErrors(): array
    {
        return $this->errors;
    }
}
