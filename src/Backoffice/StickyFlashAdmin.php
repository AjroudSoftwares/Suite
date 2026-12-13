<?php

declare(strict_types=1);

namespace App\Backoffice;

use AjroudSoftwares\AdminBundle\Attribute\AsAdmin;
use AjroudSoftwares\AdminBundle\Field\Fields;
use AjroudSoftwares\AdminBundle\Resource\Admin;
use App\Entity\StickyFlash;

/**
 * Announcements shown on the public site (one card at a time). Header and text are translated (language tabs);
 * buttons have their own admin. Saving purges the public cache (HttpCachePurger).
 */
#[AsAdmin(StickyFlash::class, label: 'admin.resource.sticky_flash', singular: 'admin.resource.sticky_flash_one', icon: 'bi:megaphone', group: 'admin.group.content', order: 10)]
final class StickyFlashAdmin extends Admin
{
    public function fields(Fields $fields): void
    {
        $fields->id();
        $fields->text('header')->filterable();
        $fields->choice('label', Colors::choices());
        $fields->richText('content');
        $fields->boolean('disabled')->filterable()->editableInList();
        $fields->children('buttons');
    }
}
