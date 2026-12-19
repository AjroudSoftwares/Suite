<?php

declare(strict_types=1);

namespace AjroudSoftwares\AdminBundle\Import;

/**
 * Gives ready-made import and export profiles. Implement it (autoconfigured), or register a PresetDirectory that
 * reads profile files from a folder.
 */
interface ProfilePresetProvider
{
    /** @return iterable<ProfilePreset> */
    public function presets(): iterable;
}
