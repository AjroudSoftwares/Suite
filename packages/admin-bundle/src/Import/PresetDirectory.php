<?php

declare(strict_types=1);

namespace AjroudSoftwares\AdminBundle\Import;

/**
 * Presets from a folder of profile files (`*.json`, as the profile bar downloads them: admin, kind, name, description,
 * settings), so a client's profiles can be prepared, versioned and delivered as files. Unreadable files are skipped.
 *
 *     $services->set('app.presets', PresetDirectory::class)->arg('$directory', '%kernel.project_dir%/config/presets');
 */
final readonly class PresetDirectory implements ProfilePresetProvider
{
    public function __construct(private string $directory)
    {
    }

    public function presets(): iterable
    {
        $files = glob($this->directory . '/*.json') ?: [];
        sort($files);
        foreach ($files as $file) {
            $data = json_decode((string) file_get_contents($file), true);
            $preset = \is_array($data) ? ProfilePreset::fromArray($data) : null;
            if ($preset !== null) {
                yield $preset;
            }
        }
    }
}
