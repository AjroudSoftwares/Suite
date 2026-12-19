<?php

declare(strict_types=1);

namespace AjroudSoftwares\AdminBundle\Import;

/**
 * Every preset of the app's ProfilePresetProvider services, by admin and kind.
 *
 * @internal
 */
final class ProfilePresets
{
    /** @var array<string, ProfilePreset>|null "admin#kind#name" => preset */
    private ?array $presets = null;

    /** @param iterable<ProfilePresetProvider> $providers */
    public function __construct(private readonly iterable $providers)
    {
    }

    /** @return array<string, string> name => description */
    public function names(string $admin, string $kind): array
    {
        $names = [];
        foreach ($this->all() as $preset) {
            if ($preset->admin === $admin && $preset->kind === $kind) {
                $names[$preset->name] = $preset->description;
            }
        }

        return $names;
    }

    public function get(string $admin, string $kind, string $name): ?ProfilePreset
    {
        return $this->all()[$admin . '#' . $kind . '#' . $name] ?? null;
    }

    /** @return array<string, ProfilePreset> */
    private function all(): array
    {
        if ($this->presets === null) {
            $this->presets = [];
            foreach ($this->providers as $provider) {
                foreach ($provider->presets() as $preset) {
                    $this->presets[$preset->admin . '#' . $preset->kind . '#' . $preset->name] ??= $preset;
                }
            }
        }

        return $this->presets;
    }
}
