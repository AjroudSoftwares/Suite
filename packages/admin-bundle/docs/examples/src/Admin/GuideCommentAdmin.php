<?php

declare(strict_types=1);

namespace App\Admin;

use AjroudSoftwares\AdminBundle\Attribute\AsAdmin;
use AjroudSoftwares\AdminBundle\Config\Action;
use AjroudSoftwares\AdminBundle\Config\AdminConfig;
use AjroudSoftwares\AdminBundle\Field\Fields;
use AjroudSoftwares\AdminBundle\Moderation\ModerationAdmin;
use App\Entity\GuideComment;

#[AsAdmin(GuideComment::class, label: 'Comments', singular: 'comment', icon: 'bi:chat', group: 'Content')]
final class GuideCommentAdmin extends ModerationAdmin
{
    public function fields(Fields $fields): void
    {
        $fields->text('author');
        $fields->textarea('text')->showOnIndex();
        $fields->relation('guide')->filterable();
        $this->status($fields);
        $fields->dateTime('createdAt');
    }

    public function configure(AdminConfig $config): void
    {
        parent::configure($config);
        // Newest first. What a visitor wrote is approved or not, never rewritten.
        $config->defaultSort('createdAt', 'DESC')->disable(Action::Edit);
    }
}
