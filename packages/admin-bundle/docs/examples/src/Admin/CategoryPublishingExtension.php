<?php

declare(strict_types=1);

namespace App\Admin;

use AjroudSoftwares\AdminBundle\Action\ActionResult;
use AjroudSoftwares\AdminBundle\Attribute\AsAction;
use AjroudSoftwares\AdminBundle\Attribute\AsAdminExtension;
use AjroudSoftwares\AdminBundle\Field\Fields;
use AjroudSoftwares\AdminBundle\Resource\AdminExtension;
use App\Entity\ArticleStatus;
use App\Entity\Category;

/**
 * Adds a field and a button to CategoryAdmin without touching it, as an optional bundle would.
 * Services come from the extension's constructor, like in an admin.
 */
#[AsAdminExtension(CategoryAdmin::class)]
final class CategoryPublishingExtension extends AdminExtension
{
    public function fields(Fields $fields): void
    {
        // Runs after CategoryAdmin::fields(): the guessed name gets a help text.
        $fields->get('name')?->help('Shown in the article list.');
    }

    #[AsAction(icon: 'bi:send-check', confirm: true)]
    public function publishDrafts(Category $category): ActionResult
    {
        $count = 0;
        foreach ($category->getArticles() as $article) {
            if ($article->getStatus() === ArticleStatus::Draft) {
                $article->setStatus(ArticleStatus::Published);
                ++$count;
            }
        }

        return ActionResult::success(\sprintf('%d drafts published in "%s".', $count, $category->getName()));
    }
}
