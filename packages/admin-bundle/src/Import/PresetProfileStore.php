<?php

declare(strict_types=1);

namespace AjroudSoftwares\AdminBundle\Import;

/**
 * Decorates the app's ProfileStore with the presets: they are listed after the saved profiles and loaded when no
 * saved profile has their name, so saving under a preset's name adjusts it, and deleting that profile restores it.
 *
 * @internal
 */
final readonly class PresetProfileStore implements ProfileStore
{
    public function __construct(private ProfileStore $inner, private ProfilePresets $presets)
    {
    }

    public function names(string $admin, string $kind): array
    {
        return array_values(array_unique([...$this->inner->names($admin, $kind), ...array_map(strval(...), array_keys($this->presets->names($admin, $kind)))]));
    }

    public function load(string $admin, string $kind, string $name): ?array
    {
        return $this->inner->load($admin, $kind, $name) ?? $this->presets->get($admin, $kind, $name)?->settings;
    }

    public function save(string $admin, string $kind, string $name, array $settings): void
    {
        $this->inner->save($admin, $kind, $name, $settings);
    }

    public function delete(string $admin, string $kind, string $name): void
    {
        $this->inner->delete($admin, $kind, $name);
    }
}
