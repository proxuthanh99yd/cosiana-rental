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

    /** @var array<string, list<array{after: string, label: string}>> */
    private array $separators = [];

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
        callable|array $callback,
        bool $showInMenu = true
    ): self {
        $this->subPages[$parentSlug][$slug] = [
            'page_title'   => $pageTitle,
            'menu_title'   => $menuTitle,
            'capability'   => $capability,
            'callback'     => $callback,
            'show_in_menu' => $showInMenu,
        ];
        return $this;
    }

    /**
     * Add a visual separator label in the submenu after a given slug.
     */
    public function addSeparator(string $parentSlug, string $afterSlug, string $label): self
    {
        $this->separators[$parentSlug][] = [
            'after' => $afterSlug,
            'label' => $label,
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
                // Use null parent to hide from menu
                $actualParent = ($page['show_in_menu'] ?? true) ? $parentSlug : null;
                add_submenu_page(
                    $actualParent,
                    $page['page_title'],
                    $page['menu_title'],
                    $page['capability'],
                    $slug,
                    $this->resolveCallback($page['callback'])
                );
            }
        }

        $this->injectSeparators();
    }

    /**
     * Inject separator labels into $GLOBALS['submenu'] after registered items.
     */
    private function injectSeparators(): void
    {
        $counter = 0;

        foreach ($this->separators as $parentSlug => $seps) {
            if (!isset($GLOBALS['submenu'][$parentSlug])) {
                continue;
            }

            $submenu = &$GLOBALS['submenu'][$parentSlug];

            foreach ($seps as $sep) {
                $position = null;

                foreach ($submenu as $index => $item) {
                    // $item[2] is the menu slug
                    if ($item[2] === $sep['after']) {
                        $position = $index;
                        break;
                    }
                }

                if ($position === null) {
                    continue;
                }

                $counter++;
                $separatorItem = [
                    '<span class="cosiana-menu-sep">' . esc_html($sep['label']) . '</span>',
                    'manage_options',
                    '#cosiana-sep-' . $counter,
                    '',
                ];

                // Re-index and insert after $position
                $submenu = array_values($submenu);

                // Find the new numeric index after re-indexing
                $newPos = null;
                foreach ($submenu as $i => $item) {
                    if ($item[2] === $sep['after']) {
                        $newPos = $i;
                        break;
                    }
                }

                if ($newPos !== null) {
                    array_splice($submenu, $newPos + 1, 0, [$separatorItem]);
                }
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
