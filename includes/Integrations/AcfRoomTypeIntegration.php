<?php

declare(strict_types=1);

namespace Cosiana\Integrations;

/**
 * Bridges ACF with the custom cosiana_room_type_meta table.
 *
 * Usage:
 *   get_field('field_name', 'room_type_42');
 *   update_field('field_name', $value, 'room_type_42');
 *
 * In ACF UI, set Location Rule → "Room Type Form" = "is equal to" → "Edit".
 */
class AcfRoomTypeIntegration
{
    private const PREFIX = 'room_type_';

    private string $metaTable;

    public function __construct()
    {
        /** @var \wpdb $wpdb */
        global $wpdb;
        $this->metaTable = $wpdb->prefix . 'cosiana_room_type_meta';
    }

    /**
     * Register all ACF hooks. Call this once from a service provider.
     */
    public function register(): void
    {
        if (!function_exists('acf_register_location_rule')) {
            return;
        }

        // Storage hooks — intercept load/update/delete for "room_type_*" pseudo-IDs
        add_filter('acf/pre_load_metadata', [$this, 'loadMetadata'], 10, 4);
        add_filter('acf/pre_update_metadata', [$this, 'updateMetadata'], 10, 5);
        add_filter('acf/pre_delete_metadata', [$this, 'deleteMetadata'], 10, 4);

        // Custom location rule so ACF UI can target "Room Type Form"
        add_action('acf/init', [$this, 'registerLocationRule']);
    }

    // ── Location Rule ────────────────────────────────────────

    public function registerLocationRule(): void
    {
        if (!function_exists('acf_register_location_rule')) {
            return;
        }

        acf_register_location_rule(
            'Cosiana\\Integrations\\Acf\\RoomTypeLocationRule'
        );
    }

    // ── Metadata Hooks ───────────────────────────────────────

    /**
     * @param mixed       $null    Default null (return non-null to short-circuit).
     * @param int|string  $postId  Post ID or pseudo-ID like "room_type_42".
     * @param string      $name    Meta key.
     * @param bool        $hidden  Whether prefixed with underscore.
     * @return mixed
     */
    public function loadMetadata($null, $postId, $name, $hidden)
    {
        $roomTypeId = $this->extractId($postId);
        if ($roomTypeId === null) {
            return $null;
        }

        $key = $hidden ? '_' . $name : $name;

        /** @var \wpdb $wpdb */
        global $wpdb;

        $value = $wpdb->get_var(
            $wpdb->prepare(
                "SELECT meta_value FROM {$this->metaTable}
                 WHERE room_type_id = %d AND meta_key = %s
                 LIMIT 1",
                $roomTypeId,
                $key,
            )
        );

        if ($value === null) {
            return $null;
        }

        return maybe_unserialize($value);
    }

    /**
     * @param mixed       $null    Default null (return non-null to short-circuit).
     * @param int|string  $postId  Post ID or pseudo-ID.
     * @param string      $name    Meta key.
     * @param mixed       $value   Meta value.
     * @param bool        $hidden  Whether prefixed with underscore.
     * @return mixed
     */
    public function updateMetadata($null, $postId, $name, $value, $hidden)
    {
        $roomTypeId = $this->extractId($postId);
        if ($roomTypeId === null) {
            return $null;
        }

        $key = $hidden ? '_' . $name : $name;

        /** @var \wpdb $wpdb */
        global $wpdb;

        $serialized = is_array($value) || is_object($value)
            ? maybe_serialize($value)
            : (string) $value;

        $exists = (bool) $wpdb->get_var(
            $wpdb->prepare(
                "SELECT meta_id FROM {$this->metaTable}
                 WHERE room_type_id = %d AND meta_key = %s
                 LIMIT 1",
                $roomTypeId,
                $key,
            )
        );

        if ($exists) {
            $wpdb->update(
                $this->metaTable,
                ['meta_value' => $serialized],
                ['room_type_id' => $roomTypeId, 'meta_key' => $key],
                ['%s'],
                ['%d', '%s'],
            );
        } else {
            $wpdb->insert(
                $this->metaTable,
                [
                    'room_type_id' => $roomTypeId,
                    'meta_key'     => $key,
                    'meta_value'   => $serialized,
                ],
                ['%d', '%s', '%s'],
            );
        }

        // Return true to tell ACF we handled it
        return true;
    }

    /**
     * @param mixed       $null    Default null.
     * @param int|string  $postId  Post ID or pseudo-ID.
     * @param string      $name    Meta key.
     * @param bool        $hidden  Whether prefixed with underscore.
     * @return mixed
     */
    public function deleteMetadata($null, $postId, $name, $hidden)
    {
        $roomTypeId = $this->extractId($postId);
        if ($roomTypeId === null) {
            return $null;
        }

        $key = $hidden ? '_' . $name : $name;

        /** @var \wpdb $wpdb */
        global $wpdb;

        $wpdb->delete(
            $this->metaTable,
            ['room_type_id' => $roomTypeId, 'meta_key' => $key],
            ['%d', '%s'],
        );

        return true;
    }

    // ── Render / Save helpers for the form template ──────────

    /**
     * Render ACF field groups that match "Room Type Form" location rule.
     * Call this inside the edit form template.
     */
    public static function renderFields(int $roomTypeId): void
    {
        if (!function_exists('acf_get_field_groups') || $roomTypeId === 0) {
            return;
        }

        $groups = acf_get_field_groups([
            'cosiana_room_type_form' => 'edit',
        ]);

        if (empty($groups)) {
            return;
        }

        $postId = self::PREFIX . $roomTypeId;

        foreach ($groups as $group) {
            $fields = acf_get_fields($group);
            if (empty($fields)) {
                continue;
            }

            echo '<div class="cosiana-acf-group">';
            echo '<h2 class="cosiana-acf-group__title">'
                . esc_html($group['title']) . '</h2>';

            echo '<table class="form-table" role="presentation">';
            foreach ($fields as $field) {
                $field['value'] = acf_get_value($postId, $field);
                $field['prefix'] = 'acf';

                echo '<tr>';
                echo '<th scope="row">';
                echo '<label for="acf-' . esc_attr($field['key']) . '">';
                echo esc_html($field['label']);
                if (!empty($field['required'])) {
                    echo ' <span class="required">*</span>';
                }
                echo '</label></th>';
                echo '<td>';
                acf_render_field_wrap($field, 'div', 'field');
                echo '</td></tr>';
            }
            echo '</table>';
            echo '</div>';
        }
    }

    /**
     * Save ACF $_POST data for a room type.
     * Call this in the controller after the main form save.
     */
    public static function saveFields(int $roomTypeId): void
    {
        if (
            !function_exists('acf_save_post')
            || $roomTypeId === 0
            || empty($_POST['acf'])
        ) {
            return;
        }

        acf_save_post(self::PREFIX . $roomTypeId);
    }

    // ── Internal ─────────────────────────────────────────────

    /**
     * Extract the numeric room_type ID from "room_type_42".
     *
     * @param mixed $postId
     */
    private function extractId($postId): ?int
    {
        if (!is_string($postId)) {
            return null;
        }

        if (strpos($postId, self::PREFIX) !== 0) {
            return null;
        }

        $id = (int) substr($postId, strlen(self::PREFIX));

        return $id > 0 ? $id : null;
    }
}
