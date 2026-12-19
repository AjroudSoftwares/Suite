<?php

declare(strict_types=1);

namespace App\Controller;

use App\Event\SitemapEvent;
use App\Repository\ArticleRepository;
use App\Repository\ServiceRepository;
use App\Service\ArticlePages;
use App\Service\ServicePages;
use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

#[Route(path: '/', name: 'bot_')]
class BotController extends AbstractController
{
    /** Indexable public pages (all of them take a `_locale` route parameter). */
    private const PAGES = ['main_index', 'main_services', 'main_aboutus', 'main_contact', 'main_terms'];

    private const LOCALES = ['fr', 'en', 'ar'];

    private const DEFAULT_LOCALE = 'fr';

    #[Route('/sitemap.xml', name: 'sitemap_xml', defaults: ['_format' => 'xml'])]
    public function index(ServicePages $pages, ServiceRepository $services, ArticlePages $articlePages, ArticleRepository $articles, EventDispatcherInterface $dispatcher): Response
    {
        $urls = [];
        foreach (self::PAGES as $route) {
            $alternates = [];
            foreach (self::LOCALES as $locale) {
                $alternates[$locale] = $this->generateUrl($route, ['_locale' => $locale], UrlGeneratorInterface::ABSOLUTE_URL);
            }
            foreach ($alternates as $locale => $loc) {
                $urls[] = ['loc' => $loc, 'alternates' => $alternates];
            }
        }

        foreach ($services->findPublished() as $service) {
            if (!$pages->isIndexable($service)) {
                continue;
            }
            $alternates = $pages->alternates($service);
            foreach ($alternates as $loc) {
                $urls[] = ['loc' => $loc, 'alternates' => $alternates];
            }
        }

        foreach ($articles->findPublished() as $article) {
            $alternates = $articlePages->alternates($article);
            foreach ($alternates as $loc) {
                $urls[] = ['loc' => $loc, 'alternates' => $alternates];
            }
        }

        // Modules' public pages (SitemapEvent).
        foreach ($dispatcher->dispatch(new SitemapEvent())->pages() as $alternates) {
            foreach ($alternates as $loc) {
                $urls[] = ['loc' => $loc, 'alternates' => $alternates];
            }
        }

        $response = new Response(
            $this->renderView('sitemap/index.xml.twig', [
                'urls' => $urls,
                'defaultLocale' => self::DEFAULT_LOCALE,
            ]),
            Response::HTTP_OK
        );
        $response->headers->set('Content-Type', 'application/xml; charset=UTF-8');
        $response->setPublic();
        $response->setMaxAge(3600);

        return $response;
    }
}
