<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\Article;
use App\Repository\ArticleRepository;
use App\Service\ArticlePages;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

#[Route(path: '/{_locale}/insights', name: 'main_', requirements: ['_locale' => '%app.locales%'])]
final class InsightsController extends AbstractController
{
    private const FEED_SIZE = 20;

    #[Route(path: '', name: 'insights')]
    public function index(ArticleRepository $articles): Response
    {
        return $this->render('main/insights/index.html.twig', ['articles' => $articles->findPublished()]);
    }

    #[Route(path: '/feed.xml', name: 'insights_feed', defaults: ['_format' => 'xml'])]
    public function feed(ArticleRepository $articles): Response
    {
        $response = $this->render('main/insights/feed.xml.twig', ['articles' => array_slice($articles->findPublished(), 0, self::FEED_SIZE)]);
        $response->headers->set('Content-Type', 'application/atom+xml; charset=UTF-8');

        return $response;
    }

    #[Route(path: '/{id}-{slug}', name: 'article', requirements: ['id' => '\d+', 'slug' => '[a-z0-9-]+'])]
    public function article(Article $article, string $slug, ArticlePages $pages, ArticleRepository $articles): Response
    {
        if (!$article->isPublished() || trim((string) $article->getTitle()) === '') {
            throw $this->createNotFoundException();
        }
        if ($slug !== ArticlePages::slug($article->getTitle())) {
            return $this->redirect($pages->path($article), Response::HTTP_MOVED_PERMANENTLY);
        }

        return $this->render('main/insights/show.html.twig', [
            'article' => $article,
            'others' => array_slice(array_filter($articles->findPublished(), static fn(Article $other) => $other !== $article), 0, 3),
            'seo_alternates' => $pages->alternates($article),
        ]);
    }
}
