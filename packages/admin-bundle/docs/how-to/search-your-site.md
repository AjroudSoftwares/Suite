---
title: Search your site with Meilisearch
summary: Give visitors a fast search that forgives typing mistakes, always up to date with what is published in each language, with Meilisearch or an engine of your own.
applies_to: 0.7
related: [how-to/publish-content.md, how-to/search-text.md, reference/php-api.md, reference/console-commands.md]
---

# Search your site with Meilisearch

**Result:** a search page for visitors. A text can be found a moment after it is published, and no longer once it is taken offline. The search of the admin's own lists stays in the database ([Search text](search-text.md)).

## 1. Turn it on

Run [Meilisearch](https://www.meilisearch.com/docs) 1.10 or later where only your server reaches it, then:

```bash
composer require symfony/http-client
```

```yaml
# config/packages/ajroud_admin.yaml
ajroud_admin:
    search:
        url: '%env(MEILISEARCH_URL)%'
        key: '%env(MEILISEARCH_KEY)%'
```

## 2. Choose the texts

```php
// src/Admin/GuideAdmin.php
public function configure(AdminConfig $config): void
{
    $config->publishing('status')->perLanguage();
    $config->siteSearch(['title', 'body', 'extras']); // the most important first
}
```

With [`publishing()`](publish-content.md), only what is published gets there. Without it, say what visitors may read:

```php
$config->siteSearch(['name', 'description'], visible: static fn (Product $product, string $locale): bool => $product->isOnSale());
```

Everything in these fields may be shown to visitors: leave out internal notes.

## 3. Create the table and fill the engine

```bash
php bin/console doctrine:migrations:diff
php bin/console doctrine:migrations:migrate
php bin/console admin:search:index
```

Run `admin:search:index` again after changing `siteSearch()`. During it, the search finds less.

## 4. Write the page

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

<!-- example: templates/guide/search.html.twig -->
```twig
{# templates/guide/search.html.twig #}
<form>
    <input type="search" name="q" value="{{ text }}" maxlength="200" aria-label="Search">
    <button>Search</button>
</form>
{% if result is null %}
    <p>The search is not available at the moment.</p>
{% else %}
    <ul>
        {% for hit in result.hits %}
            <li>
                <a href="{{ path('app_guide', {id: hit.record.id}) }}">{{ hit.extracts.title|raw }}</a>
                <p>{{ hit.extracts.body|raw }}</p> {# escaped already, with <mark> around the words found #}
            </li>
        {% else %}
            <li>Nothing found.</li>
        {% endfor %}
    </ul>
{% endif %}
```

Give it the look of your site, and a limit of requests by address with `symfony/rate-limiter`.

## 5. Send what waits

Changes go to the engine right after the response. When it is down, or when a worker makes the change, they wait in the table `admin_search_queue`. Send them every few minutes:

```bash
php bin/console admin:search:sync
```

## Try it with a real server

The tests of the bundle imitate Meilisearch. To run them with a server too (tried with Meilisearch 1.60; they use their own indexes and delete them):

```bash
MEILISEARCH_TEST_URL=http://127.0.0.1:7700 MEILISEARCH_TEST_KEY=key vendor/bin/phpunit --filter RealMeilisearchTest
```

## How it behaves

- Typing mistakes are forgiven, and Arabic is found with or without vowels and hamza.

- Each language has its index (`guide_en`, `guide_ar`). A field without a translation is searched in the main language, as the site shows it.
- `SiteSearch` reads each record again from the database and leaves out what is no longer public, so a page may have fewer results than asked.
- Changes made with SQL are not seen: run `admin:search:index`.
- `visible` is asked when the record changes. When its answer depends on the date, index again every day.

## Another engine

Implement `SearchEngine` (five methods) and make it the service:

```yaml
# config/services.yaml
services:
    AjroudSoftwares\AdminBundle\Search\SearchEngine: '@App\Search\MyEngine'
```
