<?php

declare(strict_types=1);

namespace Cosiana\Gateway;

use Cosiana\Core\Container;

/**
 * Registers the public-facing tenant payment portal.
 *
 * URL: /thanh-toan/?token=xxx          → show unpaid invoices
 * URL: /thanh-toan/?token=xxx&pay=ID   → redirect to VNPay
 */
class TenantPortalEndpoints
{
    private const QUERY_VAR = 'cosiana_portal';

    public function __construct(
        private readonly Container $container,
    ) {
    }

    /**
     * Hook into WordPress to register rewrite rules, query vars, and template handler.
     */
    public function register(): void
    {
        add_action('init', [$this, 'addRewriteRules']);
        add_filter('query_vars', [$this, 'addQueryVars']);
        add_action('template_redirect', [$this, 'handleRequest']);
    }

    /**
     * Register the rewrite rule for /thanh-toan/.
     */
    public function addRewriteRules(): void
    {
        add_rewrite_rule(
            '^thanh-toan/?$',
            'index.php?' . self::QUERY_VAR . '=1',
            'top',
        );
    }

    /**
     * Whitelist our custom query variable.
     *
     * @param array<int, string> $vars
     * @return array<int, string>
     */
    public function addQueryVars(array $vars): array
    {
        $vars[] = self::QUERY_VAR;

        return $vars;
    }

    /**
     * Intercept requests to the portal and route to the controller.
     */
    public function handleRequest(): void
    {
        if (!get_query_var(self::QUERY_VAR)) {
            return;
        }

        /** @var \Cosiana\Admin\Controllers\TenantPortalController $controller */
        $controller = $this->container->make(
            \Cosiana\Admin\Controllers\TenantPortalController::class,
        );

        // Determine action: show invoice list or initiate payment
        $invoiceId = isset($_GET['pay']) ? (int) $_GET['pay'] : 0;

        if ($invoiceId > 0) {
            $controller->pay($invoiceId);
        } else {
            $controller->index();
        }

        exit;
    }
}
