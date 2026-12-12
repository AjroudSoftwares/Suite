<?php

declare(strict_types=1);

namespace AjroudSoftwares\AdminBundle\Twig;

/**
 * Renders "prefix:name" icons as inline SVG, without any icon bundle.
 *
 * Looks in the app's assets/icons/<prefix>/<name>.svg first (the Symfony UX Icons layout, so icons imported with
 * `ux:icons:import` work), then in the bundle's icons/ folder (Bootstrap Icons used by the bundle itself).
 *
 * @internal
 */
final class IconRenderer
{
    /** @var array<string, string> */
    private array $cache = [];

    /**
     * @param list<string> $directories searched in order
     */
    public function __construct(private readonly array $directories)
    {
    }

    /**
     * @param array<string, string> $attributes added to the <svg> tag (class, aria-label…)
     */
    public function render(string $icon, array $attributes = []): string
    {
        $svg = $this->cache[$icon] ??= $this->load($icon);
        if ($svg === '') {
            return '';
        }
        $attributes += ['class' => 'admin-icon', 'aria-hidden' => 'true'];
        if (isset($attributes['aria-label'])) {
            unset($attributes['aria-hidden']);
            $attributes['role'] = 'img';
        }
        $html = '';
        foreach ($attributes as $name => $value) {
            $html .= \sprintf(' %s="%s"', $name, htmlspecialchars($value, \ENT_QUOTES));
        }

        return (string) preg_replace('/^<svg\b/', '<svg' . $html, $svg, 1);
    }

    private function load(string $icon): string
    {
        if (!preg_match('/^([a-z0-9-]+):([a-z0-9-]+)$/', $icon, $match)) {
            throw new \InvalidArgumentException(\sprintf('Icon "%s" must look like "prefix:name", e.g. "bi:house".', $icon));
        }
        foreach ($this->directories as $directory) {
            $file = \sprintf('%s/%s/%s.svg', $directory, $match[1], $match[2]);
            if (is_file($file)) {
                return trim((string) file_get_contents($file));
            }
        }

        // A missing icon must not break a page: render nothing (the label is always shown next to it).
        return '';
    }
}
