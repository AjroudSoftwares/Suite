---
title: Preview content
summary: Share a signed link that shows a record on your site before it is published, for a few days, without a login and out of search engines.
applies_to: 0.6
related: [how-to/publish-content.md, reference/admin-class.md, reference/php-api.md]
---

# Preview content

**Result:** a **Preview** button on each guide gives one link for each language, to open or to send to someone without an account.

## 1. Say which page shows the record

Turn the [publishing module](publish-content.md) on (`ajroud_admin.publishing: true`), then name the route of the page and its parameters:

<!-- example: src/Admin/GuideAdmin.php -->
```php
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
```

## 2. Let the page accept the link

The page decides what it shows. It asks `PreviewLinks` when the record is not published:

<!-- example: src/Controller/GuideController.php -->
```php
<?php

declare(strict_types=1);

namespace App\Controller;

use AjroudSoftwares\AdminBundle\Moderation\ModerationStatus;
use AjroudSoftwares\AdminBundle\Publishing\PreviewLinks;
use AjroudSoftwares\AdminBundle\Publishing\Publications;
use AjroudSoftwares\AdminBundle\Search\SearchUnavailable;
use AjroudSoftwares\AdminBundle\Search\SiteSearch;
use App\Entity\Guide;
use App\Entity\GuideComment;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

// The public pages: only what is published, in the visitor's language.
final class GuideController extends AbstractController
{
    #[Route('/{_locale}/guides', name: 'app_guides', methods: ['GET'])]
    public function index(string $_locale, EntityManagerInterface $em, Publications $publications): Response
    {
        $query = $em->createQueryBuilder()->select('g')->from(Guide::class, 'g')->orderBy('g.id');
        $publications->onlyLive($query, 'g', $_locale);

        return $this->render('guide/index.html.twig', ['guides' => $query->getQuery()->getResult()]);
    }

    #[Route('/{_locale}/search', name: 'app_search', methods: ['GET'])]
    public function search(string $_locale, Request $request, SiteSearch $search): Response
    {
        $text = $request->query->getString('q');
        try {
            $result = $search->search('guide', $text, $_locale);
        } catch (SearchUnavailable) {
            $result = null; // the engine is down, the site is not
        }

        return $this->render('guide/search.html.twig', ['text' => $text, 'result' => $result]);
    }

    #[Route('/{_locale}/guides/{id}', name: 'app_guide', methods: ['GET'])]
    public function show(Guide $guide, string $_locale, Request $request, Publications $publications, PreviewLinks $previews, EntityManagerInterface $em): Response
    {
        if (!$publications->isLive($guide, $_locale) && !$previews->isValid($request)) {
            throw $this->createNotFoundException();
        }

        return $this->render('guide/show.html.twig', [
            'guide' => $guide,
            'languages' => $publications->liveLanguages($guide),
            'comments' => $em->getRepository(GuideComment::class)->findBy(['guide' => $guide, 'status' => ModerationStatus::Approved], ['id' => 'ASC']),
        ]);
    }

    // A visitor's comment waits for approval. Programs fill the hidden "website" input; people do not see it.
    // Add a limit by address with symfony/rate-limiter.
    #[Route('/{_locale}/guides/{id}/comment', name: 'app_guide_comment', methods: ['POST'])]
    public function comment(Guide $guide, string $_locale, Request $request, Publications $publications, EntityManagerInterface $em): Response
    {
        $author = trim($request->request->getString('author'));
        $text = trim($request->request->getString('text'));
        if (!$publications->isLive($guide, $_locale) || $author === '' || mb_strlen($author) > 100 || $text === '' || mb_strlen($text) > 5000) {
            throw $this->createNotFoundException();
        }
        $comment = new GuideComment($guide, $author, $text);
        if ($request->request->getString('website') !== '') {
            $comment->moderate(ModerationStatus::Spam);
        }
        $em->persist($comment);
        $em->flush();

        return $this->redirectToRoute('app_guide', ['id' => $guide->getId(), '_locale' => $_locale, 'thanks' => 1]);
    }
}
```

## What the link does

- It is signed with the app's secret (`framework.secret`) for one exact address. Changing the id or the language in it breaks it.
- It works for 1, 7 or 30 days.
- The bundle adds `X-Robots-Tag: noindex, nofollow`, `Cache-Control: private, no-store` and `Referrer-Policy: no-referrer` to the page.
- Only users who may change or publish the record get links.

## Limits

- **A link cannot be cancelled** before its date, except all of them at once by changing `framework.secret`. Whoever has it sees the page.
- The page shows the record as it is saved. A change that waits for approval is not in it.
- A cache in front of your app must not ignore the query string, or it may serve the published page instead.

## Common errors

- **404 with a valid link:** the page does not call `isValid()`, or something hides the record earlier, such as a query with `onlyLive()`.
- **The link is refused behind a proxy:** the address the app sees differs from the one signed. Set `framework.trusted_proxies`, and `framework.router.default_uri` for links made in a command.
