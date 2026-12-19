<?php

declare(strict_types=1);

namespace AjroudSoftwares\AdminBundle\Import;

/**
 * A ready-made import or export profile shipped with an app ("Dolibarr clients", "Accountant: sales journal"): it
 * appears with the saved profiles, can be applied as is, adjusted and saved under another name. In import settings
 * a column may list alternatives (`"column": ["Nom", "Name"]`): the first one found in the file is used.
 */
final readonly class ProfilePreset
{
    /**
     * @param string       $kind     ProfileStore::IMPORT or ProfileStore::EXPORT
     * @param array<mixed> $settings ImportSettings or ExportSettings as an array
     */
    public function __construct(
        public string $admin,
        public string $kind,
        public string $name,
        public array $settings,
        public string $description = '',
    ) {
    }

    /**
     * A preset from a profile file, as the profile bar downloads it ({admin, kind, name, description, settings}).
     *
     * @param array<mixed> $data
     */
    public static function fromArray(array $data): ?self
    {
        $kind = $data['kind'] ?? ProfileStore::IMPORT;
        if (!\is_string($data['admin'] ?? null) || !\is_string($data['name'] ?? null) || !\is_array($data['settings'] ?? null) || !\in_array($kind, [ProfileStore::IMPORT, ProfileStore::EXPORT], true)) {
            return null;
        }

        return new self($data['admin'], $kind, $data['name'], $data['settings'], \is_string($data['description'] ?? null) ? $data['description'] : '');
    }
}
