<?php

declare(strict_types=1);

namespace App\Import;

use AjroudSoftwares\AdminBundle\Import\ProfilePreset;
use AjroudSoftwares\AdminBundle\Import\ProfilePresetProvider;
use AjroudSoftwares\AdminBundle\Import\ProfileStore;

/** Ready-made profiles for articles: posts exported from WordPress in, a short list for a newsletter out. */
final class ArticlePresets implements ProfilePresetProvider
{
    public function presets(): iterable
    {
        yield new ProfilePreset('article', ProfileStore::IMPORT, 'WordPress posts', [
            'fields' => [
                // Alternatives: the first column found in the file is used (case and accents aside).
                'title' => ['column' => ['post_title', 'Title']],
                'status' => ['column' => ['post_status', 'Status'], 'rules' => 'lower | map:publish=>published;*=>draft'],
                'category' => ['column' => ['category', 'Categories']],
            ],
            'mode' => 'upsert',
            'keys' => ['title'],
        ], 'CSV from WP All Export or the WordPress exporter');

        yield new ProfilePreset('article', ProfileStore::EXPORT, 'Newsletter', [
            'columns' => [['path' => 'title', 'title' => 'Title'], ['path' => 'category.name', 'title' => 'Section']],
            'format' => 'xlsx',
        ], 'Titles and sections, for the newsletter');
    }
}
