<?php

declare(strict_types=1);

namespace AjroudSoftwares\AdminBundle\Tests\Unit;

use AjroudSoftwares\AdminBundle\Import\ImportSettings;
use AjroudSoftwares\AdminBundle\Import\PresetDirectory;
use AjroudSoftwares\AdminBundle\Import\ProfileStore;
use PHPUnit\Framework\TestCase;

/** Presets as profile files in a folder; column alternatives resolved against a file's header. */
final class PresetDirectoryTest extends TestCase
{
    public function testReadsProfileFiles(): void
    {
        $directory = sys_get_temp_dir() . '/presets-' . bin2hex(random_bytes(4));
        mkdir($directory);
        file_put_contents($directory . '/a.json', json_encode(['admin' => 'client', 'name' => 'Dolibarr', 'description' => 'Third parties', 'settings' => ['fields' => []]]));
        file_put_contents($directory . '/b.json', json_encode(['admin' => 'invoice', 'kind' => 'export', 'name' => 'Accountant', 'settings' => ['columns' => []]]));
        file_put_contents($directory . '/broken.json', '{');
        $presets = [...new PresetDirectory($directory)->presets()];
        array_map(unlink(...), glob($directory . '/*') ?: []);
        rmdir($directory);

        $this->assertCount(2, $presets, 'unreadable files skipped');
        $this->assertSame(['client', ProfileStore::IMPORT, 'Dolibarr', 'Third parties'], [$presets[0]->admin, $presets[0]->kind, $presets[0]->name, $presets[0]->description]);
        $this->assertSame(ProfileStore::EXPORT, $presets[1]->kind);
    }

    public function testColumnAlternatives(): void
    {
        $settings = ImportSettings::fromArray([
            'fields' => ['name' => ['column' => ['Nom', 'Name']], 'email' => ['column' => 'e-mail'], 'city' => ['column' => 'Ville'], 'phone' => ['column' => ['Téléphone', 'Phone']]],
            'lines' => ['field' => 'lines', 'group' => ['Réf.', 'Ref'], 'fields' => []],
        ], ['NAME', 'Email', 'Ref']);

        $this->assertSame('NAME', $settings->fields['name']['column'], 'case aside, spelled as in the file');
        $this->assertSame('Email', $settings->fields['email']['column'], 'punctuation aside too');
        $this->assertSame('Ville', $settings->fields['city']['column'], 'absent: kept, shown as missing');
        $this->assertSame('Téléphone', $settings->fields['phone']['column'], 'none found: the first alternative');
        $this->assertSame('Ref', $settings->lines['group'] ?? null);
    }
}
