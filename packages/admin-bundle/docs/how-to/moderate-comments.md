---
title: Moderate public comments
summary: Receive comments from visitors as pending, approve them or mark them as spam in the admin, and show only the approved ones on your site.
applies_to: 0.7
related: [how-to/add-actions.md, how-to/create-an-admin.md, how-to/connect-ai-apps.md, reference/php-api.md]
---

# Moderate public comments

**Result:** a *Comments* list with tabs *Pending 3 · Approved · Spam*, buttons on each row and for the selected rows, and a site that shows approved comments only.

It works for anything visitors write: reviews, questions, testimonials. The entity is yours, so there is no switch and no table of the bundle.

## 1. The entity

It implements `Moderated` and starts as pending:

<!-- example: src/Entity/GuideComment.php -->
```php
<?php

declare(strict_types=1);

namespace App\Entity;

use AjroudSoftwares\AdminBundle\Moderation\Moderated;
use AjroudSoftwares\AdminBundle\Moderation\ModerationStatus;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

// What a visitor writes under a guide. It is not public until somebody approves it.
#[ORM\Entity]
class GuideComment implements \Stringable, Moderated
{
    #[ORM\Id, ORM\GeneratedValue, ORM\Column]
    private ?int $id = null;

    #[ORM\Column(enumType: ModerationStatus::class)]
    private ModerationStatus $status = ModerationStatus::Pending;

    #[ORM\Column]
    private \DateTimeImmutable $createdAt;

    public function __construct(
        #[ORM\ManyToOne]
        #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
        private Guide $guide,
        #[ORM\Column(length: 100)]
        private string $author,
        #[ORM\Column(type: Types::TEXT)]
        private string $text,
    ) {
        $this->createdAt = new \DateTimeImmutable();
    }

    public function __toString(): string
    {
        return $this->author;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getGuide(): Guide
    {
        return $this->guide;
    }

    public function getAuthor(): string
    {
        return $this->author;
    }

    public function getText(): string
    {
        return $this->text;
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function getStatus(): ModerationStatus
    {
        return $this->status;
    }

    public function getModerationStatus(): ModerationStatus
    {
        return $this->status;
    }

    public function moderate(ModerationStatus $status): void
    {
        $this->status = $status;
    }
}
```

## 2. The admin

It extends `ModerationAdmin`. Call `$this->status($fields)` where the status should appear, and `parent::configure($config)`:

<!-- example: src/Admin/GuideCommentAdmin.php -->
```php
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
```

If the property is not called `status`, override `statusProperty()`.

## 3. The site

The public page reads the approved ones and receives new ones:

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

The hidden input catches simple programs. The bundle has no public form and no spam filter: limit requests with `symfony/rate-limiter`, and call a spam service before `moderate(ModerationStatus::Spam)` if you use one.

## Who may moderate

Like any [custom action](add-actions.md), the buttons need the right to change records of this admin. The *Delete* page works as usual.

## AI apps

With access to this admin, an app reads comments. It never sets the status, and at the *drafts* level a change to an approved comment waits for a person. What visitors write is data, not instructions to the app.

## Limits

- One level of comments: answers are up to your entity.
- Nobody is notified of a pending comment. The number is on the tab; add a [dashboard widget](build-the-dashboard.md) if you want it on the first page.
