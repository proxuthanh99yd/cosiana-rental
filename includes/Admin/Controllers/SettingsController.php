<?php

declare(strict_types=1);

namespace Cosiana\Admin\Controllers;

use Cosiana\Core\Http\Request;
use Cosiana\Services\NotificationService;

class SettingsController
{
    /** @var string WordPress option key */
    private const OPTION_KEY = 'cosiana_rental_settings';

    public function index(Request $request): void
    {
        $action = (string) $request->get('action', '');

        match ($action) {
            'save' => $this->saveSettings($request),
            default => $this->showSettings(),
        };
    }

    private function showSettings(): void
    {
        $saved = get_option(self::OPTION_KEY, []);

        if (!is_array($saved)) {
            $saved = [];
        }

        $settings = array_merge(NotificationService::getDefaults(), $saved);

        $this->render('admin/settings/form', [
            'pageTitle' => __('Settings', 'cosiana-rental'),
            'settings'  => $settings,
        ]);
    }

    private function saveSettings(Request $request): void
    {
        check_admin_referer('cosiana_settings');

        $settings = [
            'reminder_email_enabled'   => (bool) $request->get('reminder_email_enabled', ''),
            'reminder_days'            => $this->sanitizeReminderDays($request->get('reminder_days', '7,3,1')),
            'reminder_email_subject'   => sanitize_text_field($request->get('reminder_email_subject', '')),
            'reminder_email_from_name' => sanitize_text_field($request->get('reminder_email_from_name', '')),
        ];

        // Apply defaults for empty values
        $defaults = NotificationService::getDefaults();
        if (empty($settings['reminder_email_subject'])) {
            $settings['reminder_email_subject'] = $defaults['reminder_email_subject'];
        }
        if (empty($settings['reminder_email_from_name'])) {
            $settings['reminder_email_from_name'] = $defaults['reminder_email_from_name'];
        }

        update_option(self::OPTION_KEY, $settings);

        $this->addNotice('success', __('Settings saved.', 'cosiana-rental'));
        $this->redirect(admin_url('admin.php?page=cosiana-rental-settings'));
    }

    /**
     * Sanitize reminder days input — comma-separated positive integers.
     */
    private function sanitizeReminderDays(string $input): string
    {
        $parts = explode(',', $input);
        $days = [];

        foreach ($parts as $part) {
            $num = (int) trim($part);
            if ($num >= 0) {
                $days[] = $num;
            }
        }

        $days = array_unique($days);
        rsort($days);

        return implode(',', $days);
    }

    protected function addNotice(string $type, string $message): void
    {
        /** @var array<int, array{type: string, message: string}> $notices */
        $notices = get_transient('cosiana_rental_notices') ?: [];
        $notices[] = ['type' => $type, 'message' => $message];
        set_transient('cosiana_rental_notices', $notices, 30);
    }

    protected function redirect(string $url): never
    {
        if (!headers_sent()) {
            wp_safe_redirect($url);
            exit;
        }

        printf(
            '<script>window.location.replace(%s);</script>'
            . '<noscript><meta http-equiv="refresh" content="0;url=%s"></noscript>',
            wp_json_encode($url),
            esc_url($url),
        );
        exit;
    }

    /** @param array<string, mixed> $data */
    private function render(string $template, array $data = []): void
    {
        extract($data, EXTR_SKIP);
        include COSIANA_RENTAL_DIR . 'templates/' . $template . '.php';
    }
}
