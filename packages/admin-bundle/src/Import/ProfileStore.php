<?php

declare(strict_types=1);

namespace AjroudSoftwares\AdminBundle\Import;

/**
 * Saved import and export profiles: per admin and kind ("import" or "export"), named settings reused for the next
 * file from (or for) the same place. Settings are plain arrays: for an import
 * `{fields: {name: {column, value, rules}}, mode, keys, createMissing}`, for an export
 * `{columns: [{path, title}], format, delimiter, …}` (ExportSettings). The bundle keeps them in the session
 * (SessionExchangeStore); an app aliases this interface to its own storage to share them between users.
 */
interface ProfileStore
{
    public const string IMPORT = 'import';
    public const string EXPORT = 'export';

    /** @return list<string> the profile names of an admin, sorted */
    public function names(string $admin, string $kind): array;

    /** @return array<mixed>|null the settings of a profile, null when there is none by that name */
    public function load(string $admin, string $kind, string $name): ?array;

    /** @param array<mixed> $settings creates the profile, or replaces the one with that name */
    public function save(string $admin, string $kind, string $name, array $settings): void;

    public function delete(string $admin, string $kind, string $name): void;
}
