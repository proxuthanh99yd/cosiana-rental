<?php

declare(strict_types=1);

namespace Cosiana\Core\Http;

use Cosiana\Core\Container;

class Router
{
    /** @var array<string, array{page_title: string, menu_title: string, capability: string, callback: callable|array}> */
    private array $pages = [];

    /** @var array<string, array<string, array{page_title: string, menu_title: string, capability: string, callback: callable|array}>> */
    private array $subPages = [];

    private string $iconUrl;
    private ?int $position;

    public function __construct(
        private readonly Container $container,
        private readonly string $slug,
        string $iconUrl = 'dashicons-building',
        ?int $position = null
    ) {
        $this->iconUrl = $iconUrl;
        $this->position = $position;
    }

    public function addPage(
        string $slug,
        string $pageTitle,
        string $menuTitle,
        string $capability,
        callable|array $callback
    ): self {
        $this->pages[$slug] = [
            'page_title' => $pageTitle,
            'menu_title' => $menuTitle,
            'capability' => $capability,
            'callback'   => $callback,
        ];
        return $this;
    }

    public function addSubPage(
        string $parentSlug,
        string $slug,
        string $pageTitle,
        string $menuTitle,
        string $capability,
        callable|array $callback
    ): self {
        $this->subPages[$parentSlug][$slug] = [
            'page_title' => $pageTitle,
            'menu_title' => $menuTitle,
            'capability' => $capability,
            'callback'   => $callback,
        ];
        return $this;
    }

    public function register(): void
    {
        add_action('admin_menu', [$this, 'registerMenus']);
    }

    public function registerMenus(): void
    {
        foreach ($this->pages as $slug => $page) {
            add_menu_page(
                $page['page_title'],
                $page['menu_title'],
                $page['capability'],
                $slug,
                $this->resolveCallback($page['callback']),
                $this->iconUrl,
                $this->position
            );
        }

        foreach ($this->subPages as $parentSlug => $children) {
            foreach ($children as $slug => $page) {
                add_submenu_page(
                    $parentSlug,
                    $page['page_title'],
                    $page['menu_title'],
                    $page['capability'],
                    $slug,
                    $this->resolveCallback($page['callback'])
                );
            }
        }
    }

    private function resolveCallback(callable|array $callback): callable
    {
        if (is_array($callback) && is_string($callback[0]) && class_exists($callback[0])) {
            return function () use ($callback): void {
                $controller = $this->container->make($callback[0]);
                $method = $callback[1];
                $controller->$method(new Request());
            };
        }

        return $callback;
    }
}
