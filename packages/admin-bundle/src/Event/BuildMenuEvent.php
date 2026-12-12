<?php

declare(strict_types=1);

namespace AjroudSoftwares\AdminBundle\Event;

use AjroudSoftwares\AdminBundle\Menu\MenuItem;

/**
 * Dispatched once per request when the sidebar is built. Listen to it to add, reorder or remove entries.
 * Example: docs/examples/src/EventListener/AdminMenuListener.php.
 */
final class BuildMenuEvent
{
    /** @var list<MenuItem> */
    private array $items;

    /**
     * @param list<MenuItem> $items
     */
    public function __construct(array $items)
    {
        $this->items = $items;
    }

    public function add(MenuItem $item): self
    {
        $this->items[] = $item;

        return $this;
    }

    /**
     * Appends an entry to the section with this label (for example an admin group), or creates the section at the
     * end of the menu when there is none.
     */
    public function addToSection(string $section, MenuItem $item): self
    {
        foreach ($this->items as $index => $existing) {
            if ($existing->isSection() && $existing->label === $section) {
                $this->items[$index] = $existing->withChild($item);

                return $this;
            }
        }

        return $this->add(MenuItem::section($section, [$item]));
    }

    /** Removes every top-level entry with this label. */
    public function remove(string $label): self
    {
        $this->items = array_values(array_filter($this->items, static fn (MenuItem $item): bool => $item->label !== $label));

        return $this;
    }

    /** @return list<MenuItem> */
    public function items(): array
    {
        return $this->items;
    }
}
