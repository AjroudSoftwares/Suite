<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\Article;
use App\Repository\ArticleRepository;
use Doctrine\ORM\EntityManagerInterface;
use Gedmo\Translatable\Entity\Translation;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Twig\Attribute\AsTwigFunction;

/** URLs of the articles: /{locale}/insights/{id}-{slug}, the slug coming from the translated title. */
final class ArticlePages
{
    private ?bool $any = null;

    public function __construct(
        private readonly UrlGeneratorInterface $router,
        private readonly EntityManagerInterface $entityManager,
        private readonly ArticleRepository $articles,
        #[Autowire(param: 'app.locales')]
        private readonly string $locales,
        #[Autowire(param: 'kernel.default_locale')]
        private readonly string $defaultLocale,
    ) {
    }

    /** The section appears in the menu once it has something to show in this language. */
    #[AsTwigFunction('has_articles')]
    public function any(): bool
    {
        return $this->any ??= $this->articles->findPublished() !== [];
    }

    #[AsTwigFunction('article_path')]
    public function path(Article $article): string
    {
        return $this->router->generate('main_article', self::parameters($article, $article->getTitle()));
    }

    #[AsTwigFunction('article_url')]
    public function url(Article $article): string
    {
        return $this->router->generate('main_article', self::parameters($article, $article->getTitle()), UrlGeneratorInterface::ABSOLUTE_URL);
    }

    /** @return array<string, string> absolute URL per locale the article is written in */
    public function alternates(Article $article): array
    {
        // Scalar query: the untranslated (default locale) title, whatever the current language is.
        $default = $this->entityManager
            ->createQuery('SELECT a.title FROM ' . Article::class . ' a WHERE a.id = :id')
            ->setParameter('id', $article->getId())
            ->getSingleScalarResult();
        $default = is_scalar($default) ? (string) $default : null;
        $translations = $this->entityManager->getRepository(Translation::class)->findTranslations($article);

        $urls = [];
        foreach (explode('|', $this->locales) as $locale) {
            $title = $locale === $this->defaultLocale ? $default : ($translations[$locale]['title'] ?? null);
            if (trim((string) $title) !== '') {
                $urls[$locale] = $this->router->generate(
                    'main_article',
                    ['_locale' => $locale] + self::parameters($article, $title),
                    UrlGeneratorInterface::ABSOLUTE_URL,
                );
            }
        }

        return $urls;
    }

    /** @return array{id: int|null, slug: string} */
    private static function parameters(Article $article, ?string $title): array
    {
        return ['id' => $article->getId(), 'slug' => self::slug($title)];
    }

    public static function slug(?string $title): string
    {
        return ServicePages::slug($title, 'article');
    }
}
