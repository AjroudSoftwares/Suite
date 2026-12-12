<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use AjroudSoftwares\AdminBundle\Routing\AdminRouteLoader;
use AjroudSoftwares\AdminBundle\Routing\AdminUrls;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Old admin URLs (Sonata's /admin/app/…, the /backoffice preview) lead to the same page of the new admin:
 * bookmarks and the links stored in older notifications keep working.
 */
final class LegacyAdminRedirectController extends AbstractController
{
    /** Sonata admin code (/admin/app/<code>/…) => admin name. */
    private const array ADMINS = [
        'admin' => 'user',
        'contact' => 'contact',
        'meeting' => 'meeting',
        'prospect' => 'prospect',
        'client' => 'client',
        'quote' => 'quote',
        'invoice' => 'invoice',
        'service' => 'service',
        'article' => 'article',
        'project' => 'project',
        'stickyflash' => 'sticky-flash',
        'button' => 'button',
        'feedcategory' => 'feed-category',
        'feedprovider' => 'feed-provider',
    ];

    public function __construct(private readonly AdminUrls $urls)
    {
    }

    #[Route(path: '/admin/dashboard', name: 'legacy_admin_dashboard', methods: ['GET'])]
    public function dashboard(): RedirectResponse
    {
        return $this->redirectToRoute(AdminRouteLoader::DASHBOARD, status: Response::HTTP_MOVED_PERMANENTLY);
    }

    #[Route(path: '/admin/app/{code}/{rest}', name: 'legacy_admin_page', requirements: ['code' => '[a-z]+', 'rest' => '.*'], defaults: ['rest' => ''], methods: ['GET'])]
    public function page(string $code, string $rest): RedirectResponse
    {
        $admin = self::ADMINS[$code] ?? null;
        if ($admin === null) {
            return $this->dashboard();
        }
        $url = match (true) {
            (bool) preg_match('#^([^/]+)/(edit|show)$#', $rest, $m) => $this->urls->generate($admin, $m[2] === 'show' ? 'detail' : 'edit', $m[1]),
            $rest === 'create' => $this->urls->generate($admin, 'new'),
            default => $this->urls->generate($admin),
        };

        return $this->redirect($url, Response::HTTP_MOVED_PERMANENTLY);
    }

    #[Route(path: '/backoffice/{path}', name: 'legacy_backoffice', requirements: ['path' => '.*'], defaults: ['path' => ''], methods: ['GET'])]
    public function backoffice(string $path): RedirectResponse
    {
        return $this->redirect('/admin/' . $path, Response::HTTP_MOVED_PERMANENTLY);
    }
}
