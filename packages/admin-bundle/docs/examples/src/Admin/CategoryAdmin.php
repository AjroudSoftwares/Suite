<?php

declare(strict_types=1);

namespace App\Admin;

use AjroudSoftwares\AdminBundle\Attribute\AsAdmin;
use AjroudSoftwares\AdminBundle\Field\Fields;
use AjroudSoftwares\AdminBundle\Resource\Admin;
use App\Entity\Category;

#[AsAdmin(Category::class, label: 'Categories', singular: 'category', icon: 'bi:tags', group: 'Content')]
final class CategoryAdmin extends Admin
{
    public function fields(Fields $fields): void
    {
        // Every field guessed from the entity, plus its articles, managed from the category's detail page.
        $fields->guess();
        $fields->children('articles');
    }
}
