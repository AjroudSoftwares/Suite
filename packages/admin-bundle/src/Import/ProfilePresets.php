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

    /**
     * The import preset a file seems made for: the one with the most columns in its header, when at least three of them
     * and most of the preset's fields are there. Null when none stands out.
     *
     * @param list<string> $header
     */
    public function recognise(string $admin, array $header): ?string
    {
        $titles = array_flip(array_map(ValueReader::key(...), $header));
        [$best, $most] = [null, 2];
        foreach ($this->all() as $preset) {
            if ($preset->admin !== $admin || $preset->kind !== ProfileStore::IMPORT) {
                continue;
            }
            $settings = ImportSettings::fromArray($preset->settings, $header);
            $columns = array_filter([...array_column($settings->fields, 'column'), ...array_column($settings->lines['fields'] ?? [], 'column')], \is_string(...));
            $found = \count(array_filter($columns, static fn (string $column): bool => isset($titles[ValueReader::key($column)])));
            if ($found > $most && 2 * $found > \count($columns)) {
                [$best, $most] = [$preset->name, $found];
            }
        }

        return $best;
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
