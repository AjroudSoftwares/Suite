---
title: Publish content
summary: Give the records of an admin a workflow (draft, in review, approved, published), a separate right to publish and a state for each language.
applies_to: 0.6
related: [how-to/keep-revisions.md, how-to/preview-content.md, how-to/schedule-publishing.md, how-to/restrict-access.md, how-to/translate-fields.md, how-to/connect-ai-apps.md, reference/admin-class.md, decisions/0011-publishing-in-the-bundle.md]
---

# Publish content

**Result:** a writer prepares a guide and sends it to review, a reviewer publishes it, in English today and in Arabic next week. What is online never changes without someone who may publish, and what goes online is what they approved.

## 1. Turn it on

```bash
composer require symfony/workflow
```

<!-- example: config/packages/ajroud_admin_publishing.yaml -->
```yaml
# config/packages/ajroud_admin.yaml
ajroud_admin:
    publishing: true
    editing: true
    media: true
    sources: true
    comments: true
    two_factor: true
    search:
        url: '%env(MEILISEARCH_URL)%'
        key: '%env(MEILISEARCH_KEY)%'
    access:
        ROLE_WRITER:
            edit: [guide]
        ROLE_REVIEWER:
            edit: [guide]
            publish: [guide]
```

The entity needs a column for the state, a string or a backed enum with the four places:

<!-- example: src/Entity/GuideStatus.php -->
```php
<?php

declare(strict_types=1);

namespace App\Entity;

// The four places of the built-in workflow. A plain string column works too.
enum GuideStatus: string
{
    case Draft = 'draft';
    case InReview = 'in_review';
    case Approved = 'approved';
    case Published = 'published';
}
```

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

`schedulable()`, `revisions()`, `safeEditing()` and `preview()` are optional ([Schedule publishing](schedule-publishing.md), [Keep revisions](keep-revisions.md), [Edit together](edit-together.md), [Preview content](preview-content.md)). Then create the tables (`admin_language_state`, `admin_change`, `admin_revision` and `admin_schedule`):

```bash
php bin/console doctrine:migrations:diff
php bin/console doctrine:migrations:migrate
```

New records are drafts. The state leaves the form, imports and the list's quick edit: only the buttons of the record's page change it, and the list can be filtered by it.

## 2. Hide drafts on your site

**The bundle does not hide anything by itself.** Your own pages ask `Publications`:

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

`PreviewLinks` is for [preview links](preview-content.md). Do the same everywhere records come out: feeds, sitemaps, search, APIs. `liveLanguages()` is what the language menu and the `hreflang` links need.

## 3. Say who may publish

| Transition | From | To | Right |
|---|---|---|---|
| `submit` | draft | in review | edit |
| `request_changes` | in review, approved | draft | publish |
| `approve` | in review | approved | publish |
| `publish` | draft, in review, approved | published | publish |
| `unpublish` | published | draft | publish |

The admin's own role may do everything; `ajroud_admin.access` gives the `publish` level to other roles, as above. Your own code checks it with `is_granted('ADMIN_GUIDE_PUBLISH')`.

Someone without this right can still correct a published record: their change waits, and the published version stays. Those who may publish see it on the list page and on the record's page, open it in the form, and save or discard it. The author sees their waiting change when they open the form again.

**What is approved or [planned](schedule-publishing.md) is not online yet, so their change is saved at once, and the approval ends:** the record goes back to review, its planned publication is cancelled, and the record's page says who changed it and when. The author is told too. This holds for every way to change a record: the form, the quick edit, an import, its sources, a restored version and AI apps. Someone who may publish can correct an approved record without ending its approval, and saving without a change ends nothing.

Three things cannot wait and are refused with a message: a new image, a quick edit in the list, and an import, when they touch something published.

[AI apps](connect-ai-apps.md) get a tool to submit a record, and none to publish it, whatever their level. Their changes to something published always wait, and their changes to something approved send it back to review, even when the person who connected them may publish.

## 4. One state for each language

`->perLanguage()` gives each content language its own state. The main language keeps the entity's column. Without it, one state covers them all.

- A language without any text cannot be submitted or published.
- A field that is not translated is shown by every language: changing it touches what is online as soon as one language is.
- An approval is for one language: a change of the Arabic text ends the Arabic approval only.
- Where a translation is missing, pages usually show the main text. Changing the main text therefore counts as changing that page too.

For content that already existed, give the translations the state of their record, once:

```bash
php bin/console admin:publishing:init guide
```

## Check a record before it goes online

Constraints of the validation group `publish` are checked, with the default ones, when a transition makes the record public. A draft can then be saved incomplete:

```php
#[Assert\NotBlank(groups: ['publish'])]
private ?string $body = null;
```

## Use your own workflow

Declare a state machine in `framework.workflows` and say which places are public:

```php
$config->publishing('status')->workflow('editorial', 'online');
```

What enters or leaves a public place needs the right to publish. Add `metadata: { right: publish }` to another transition to ask for it there too. Guards and listeners of the workflow run as usual; the context has the `locale`. Translate its names with the keys `publishing.place.<name>` and `publishing.transition.<name>` (domain `AjroudAdmin`). AI apps can submit only if it has a `submit` transition that does not need the right to publish.

An approval is a place that only the right to publish leads to, on the way to a public one, like `approved` in the built-in workflow. A change by someone without the right sends the record back to the place before it. That move is not a transition: guards and listeners of the workflow do not see it.

`beforeSave()` and `afterSave()` of the admin also run on a transition, for example to set a publication date.

## Limits

- What a reviewer approves is the record as it is when they press the button. If their page has been open for a while, reload it first.
- An [action](add-actions.md) of yours, or your own code, can change anything, the state included, and ends no approval. Restrict it with `#[AsAction(role: 'ADMIN_GUIDE_PUBLISH')]`.
- Deleting a published record needs the right to delete, not to publish.
- Two admins of the same entity: give both the same `publishing()` call. The first one found answers for your site.
- With `perLanguage()`, the entity's id must be a number or a string.

## Common errors

- **"add publishing: true under ajroud_admin":** the admin calls `publishing()` while the module is off.
- **"composer require symfony/workflow":** the package is missing.
- **No Publish button:** the user has the `edit` level only, or the language has no text yet.
