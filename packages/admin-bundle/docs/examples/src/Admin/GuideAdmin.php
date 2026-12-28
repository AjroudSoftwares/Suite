<?php

declare(strict_types=1);

namespace App\Admin;

use AjroudSoftwares\AdminBundle\Attribute\AsAdmin;
use AjroudSoftwares\AdminBundle\Block\BlockType;
use AjroudSoftwares\AdminBundle\Config\AdminConfig;
use AjroudSoftwares\AdminBundle\Field\Fields;
use AjroudSoftwares\AdminBundle\Resource\Admin;
use App\Entity\Guide;

#[AsAdmin(Guide::class, label: 'Guides', singular: 'guide', icon: 'bi:journal-text', group: 'Content')]
final class GuideAdmin extends Admin
{
    public function fields(Fields $fields): void
    {
        $fields->id();
        $fields->text('title');
        $fields->choice('status', []); // where the state is shown; only the workflow changes it
        $fields->integer('minutes')->editableInList();
        $fields->image('cover');
        $fields->richText('body');
        $fields->blocks('extras', [...BlockType::builtIn(), new BlockType('steps', 'Steps', ['items' => BlockType::LONG_TEXT], ['items' => 'One step per line'])]);
    }

    public function configure(AdminConfig $config): void
    {
        $config->defaultSort('id', 'ASC')->importable();
        // Draft, in review, approved, published; English can be online while Arabic is still a draft.
        $config->publishing('status')->perLanguage()->schedulable();
        $config->revisions(keep: 20);
        $config->sources(); // texts cite them with [^1]
        $config->comments(); // the team discusses the text in the admin
        $config->siteSearch(['title', 'body', 'extras']); // only what is published, in each language
        $config->safeEditing(); // keeps unsaved text, and two writers from overwriting each other
        $config->preview('app_guide', static fn (Guide $guide, string $locale): array => ['id' => $guide->getId(), '_locale' => $locale]);
    }
}
