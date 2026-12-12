<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\Service;
use Doctrine\ORM\EntityManagerInterface;
use Gedmo\Translatable\Entity\Translation;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\String\Slugger\AsciiSlugger;
use Twig\Attribute\AsTwigFunction;

/** URLs of the service detail pages: /{locale}/services/{id}-{slug}, the slug coming from the translated title. */
final readonly class ServicePages
{
    /** Below this many characters a page is too thin for search engines: it stays out of the index and the sitemap. */
    private const MIN_INDEXABLE_LENGTH = 300;

    public function __construct(
        private UrlGeneratorInterface $router,
        private EntityManagerInterface $entityManager,
        #[Autowire(param: 'app.locales')]
        private string $locales,
        #[Autowire(param: 'kernel.default_locale')]
        private string $defaultLocale,
    ) {
    }

    public static function slug(?string $title, string $fallback = 'service'): string
    {
        $slug = new AsciiSlugger()->slug(self::plainText($title))->lower()->toString();

        return $slug !== '' ? $slug : $fallback;
    }

    #[AsTwigFunction('plain_text')]
    public static function plainText(?string $html): string
    {
        $text = html_entity_decode(strip_tags(str_replace('<', ' <', (string) $html)), ENT_QUOTES | ENT_HTML5);

        return trim((string) preg_replace('/\s+/u', ' ', $text));
    }

    /** Path of the page in the current language. */
    #[AsTwigFunction('service_path')]
    public function path(Service $service): string
    {
        return $this->router->generate('main_service', ['id' => $service->getId(), 'slug' => self::slug($service->getTitle())]);
    }

    /** @return array<string, string> absolute URL per locale */
    public function alternates(Service $service): array
    {
        // Scalar query: the untranslated (default locale) title, whatever the current language is.
        $default = $this->entityManager
            ->createQuery('SELECT s.title FROM ' . Service::class . ' s WHERE s.id = :id')
            ->setParameter('id', $service->getId())
            ->getSingleScalarResult();
        $default = is_scalar($default) ? (string) $default : null;
        $translations = $this->entityManager->getRepository(Translation::class)->findTranslations($service);

        $urls = [];
        foreach (explode('|', $this->locales) as $locale) {
            $title = $locale === $this->defaultLocale ? $default : ($translations[$locale]['title'] ?? null);
            $urls[$locale] = $this->router->generate('main_service', [
                '_locale' => $locale,
                'id' => $service->getId(),
                'slug' => self::slug($title),
            ], UrlGeneratorInterface::ABSOLUTE_URL);
        }

        return $urls;
    }

    public function isIndexable(Service $service): bool
    {
        return mb_strlen(self::plainText($service->getDescription())) >= self::MIN_INDEXABLE_LENGTH;
    }
}
