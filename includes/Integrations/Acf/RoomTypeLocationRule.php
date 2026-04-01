<?php

declare(strict_types=1);

namespace Cosiana\Integrations\Acf;

/**
 * Custom ACF Location Rule: "Room Type Form".
 *
 * Allows users to assign field groups to the Room Type edit screen
 * via ACF UI: Location → "Room Type Form" is equal to "Edit".
 */
class RoomTypeLocationRule extends \ACF_Location
{
    /** @var string */
    public $name = 'cosiana_room_type_form';

    /** @var string */
    public $label = '';

    /** @var string */
    public $category = 'cosiana';

    public function initialize(): void
    {
        $this->label    = __('Room Type Form', 'cosiana-rental');
        $this->category = __('Cosiana Rental', 'cosiana-rental');
    }

    /**
     * Return choices for the rule value dropdown.
     *
     * @param array<string, mixed> $rule
     * @return array<string, string>
     */
    public function get_values($rule): array
    {
        return [
            'edit' => __('Edit', 'cosiana-rental'),
            'new'  => __('New', 'cosiana-rental'),
        ];
    }

    /**
     * Evaluate whether the current screen matches this rule.
     *
     * @param array<string, mixed> $rule
     * @param array<string, mixed> $screen
     * @return bool
     */
    public function match($rule, $screen, $field_group = null)
    {
        $formAction = $screen['cosiana_room_type_form'] ?? '';

        if (empty($formAction)) {
            return false;
        }

        $result = ($formAction === ($rule['value'] ?? ''));

        if (($rule['operator'] ?? '==') === '!=') {
            $result = !$result;
        }

        return $result;
    }
}
