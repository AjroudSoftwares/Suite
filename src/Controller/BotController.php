<?php

declare(strict_types=1);

namespace App\Controller;

use App\Event\SitemapEvent;
use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

#[Route(path: '/', name: 'bot_')]
class BotController extends AbstractController
{
    /** Indexable public pages (all of them take a `_locale` route parameter). */
    private const PAGES = ['main_index', 'main_aboutus', 'main_contact', 'main_terms'];

    /** @param non-empty-list<string> $siteLocales */
    public function __construct(
        #[Autowire('%app.site_locales%')]
        private readonly array $siteLocales,
    ) {
    }

    #[Route('/sitemap.xml', name: 'sitemap_xml', defaults: ['_format' => 'xml'])]
    public function index(EventDispatcherInterface $dispatcher): Response
    {
        $urls = [];
        foreach (self::PAGES as $route) {
            $alternates = [];
            foreach ($this->siteLocales as $locale) {
                $alternates[$locale] = $this->generateUrl($route, ['_locale' => $locale], UrlGeneratorInterface::ABSOLUTE_URL);
            }
            foreach ($alternates as $locale => $loc) {
                $urls[] = ['loc' => $loc, 'alternates' => $alternates];
            }
        }

        // Pages listed by SitemapEvent listeners: modules' pages.
        foreach ($dispatcher->dispatch(new SitemapEvent())->pages() as $alternates) {
            foreach ($alternates as $loc) {
                $urls[] = ['loc' => $loc, 'alternates' => $alternates];
            }
        }

        $response = new Response(
            $this->renderView('sitemap/index.xml.twig', [
                'urls' => $urls,
                'defaultLocale' => $this->siteLocales[0],
            ]),
            Response::HTTP_OK
        );
        $response->headers->set('Content-Type', 'application/xml; charset=UTF-8');
        $response->setPublic();
        $response->setMaxAge(3600);

        return $response;
    }
}
