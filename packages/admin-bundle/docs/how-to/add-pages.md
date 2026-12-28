---
title: Add your own pages
summary: Show your own controllers inside the admin (layout, menu entry, access) and add items to the top bar, such as a notification bell.
applies_to: 0.1
related: [how-to/add-menu-items.md, how-to/override-templates.md, reference/twig-blocks.md]
---

# Add your own pages

**Result:** a page of yours (a report, a settings screen) with the admin's sidebar, top bar and look, highlighted in the menu.

## 1. The controller

Put its route under the admin prefix, so your firewall rule protects it, and check the role yourself as well:

<!-- example: src/Controller/StatisticsController.php -->
```php
<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\Article;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

// A page of your own inside the admin: under the admin prefix, protected like the admin, with its layout.
// The menu entry comes from AdminMenuListener (route app_admin_statistics).
#[IsGranted('ROLE_ADMIN')]
final class StatisticsController extends AbstractController
{
    #[Route('/admin/statistics', name: 'app_admin_statistics', methods: ['GET'])]
    public function __invoke(EntityManagerInterface $em): Response
    {
        $total = (int) $em->createQuery('SELECT COUNT(a.id) FROM ' . Article::class . ' a')->getSingleScalarResult();

        return $this->render('admin/statistics.html.twig', ['total' => $total]);
    }
}
```

## 2. The template

Extend `admin_layout()` and fill `page_title` and `content` ([Twig blocks](../reference/twig-blocks.md)). The bundle's components (cards, `admin-stat-value`…) and Bootstrap classes are available.

<!-- example: templates/admin/statistics.html.twig -->
```twig
{# templates/admin/statistics.html.twig: extends the admin layout (admin_layout() also works in dialogs). #}
{% extends admin_layout() %}

{% block page_title %}Statistics{% endblock %}

{% block content %}
    <div class="card admin-card">
        <div class="card-body">
            <p class="admin-stat-value">{{ total }}</p>
            <p class="text-body-secondary mb-0">articles in the database, archived ones included.</p>
        </div>
    </div>
{% endblock %}
```

## 3. The menu entry

Add it with a `BuildMenuEvent` listener; `addToSection()` puts it next to your admins ([add menu items](add-menu-items.md)). The entry is highlighted on its route.

## In a dialog

A link with `data-admin-modal` opens your page in the admin's dialog: `admin_layout()` then renders only its title and content. When its form succeeds, answer with `AdminResponse::done($request, $url)`: a redirect for a full page, or a 204 that closes the dialog and opens `$url` (your flash messages show there). A form with errors answers 422 to stay in the dialog.

```php
use AjroudSoftwares\AdminBundle\Http\AdminResponse;

if ($form->isSubmitted() && $form->isValid()) {
    // … do the work
    $this->addFlash('success', 'Sent.');

    return AdminResponse::done($request, $this->generateUrl('app_admin_statistics'));
}

return $this->render('admin/send.html.twig', ['form' => $form], new Response(status: $form->isSubmitted() ? 422 : 200));
```

## Return to the page the user came from

When a form carries a return address, never redirect to it unchecked: a crafted link could send your user to another site. `LocalUrl::filter()` keeps only a path of your site and gives `null` otherwise:

```php
use AjroudSoftwares\AdminBundle\Http\LocalUrl;

$url = LocalUrl::filter($request->query->get('back')) ?? $this->generateUrl('app_admin_statistics');

return AdminResponse::done($request, $url);
```

## Top-bar items

Override `_topbar.html.twig` in your admin templates folder, extend the bundle's and fill `topbar_items`:

```twig
{# templates/admin/_topbar.html.twig #}
{% extends '@AjroudAdmin/_topbar.html.twig' %}

{% block topbar_items %}
    <a class="btn admin-icon-btn" href="{{ path('app_notifications') }}" aria-label="Notifications">
        {{ admin_icon('bi:bell') }}
    </a>
{% endblock %}
```

A counter goes inside the button as `<span class="badge rounded-pill text-bg-danger">3</span>`: the bundle pins it to the button's corner (on the correct side in right-to-left).

A dropdown follows the bundle's pattern, with no JavaScript needed: `<details class="dropdown admin-dropdown" data-admin-dropdown><summary class="btn admin-icon-btn">…</summary><ul class="dropdown-menu dropdown-menu-end">…</ul></details>`.

## Rules

- Your page must check access itself (`#[IsGranted]`): the bundle protects only its own routes.
- Use `admin_layout()` rather than the layout's file name, so the page also works in a dialog.
