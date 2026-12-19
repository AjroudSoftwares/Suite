<?php

declare(strict_types=1);

namespace App\Api;

use App\Entity\Article;
use App\Entity\Service;
use App\Service\ArticlePages;
use App\Service\ServicePages;
use DateTimeInterface;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\EntityManagerInterface;
use Gedmo\Translatable\Entity\Repository\TranslationRepository;
use Gedmo\Translatable\Entity\Translation;
use Gedmo\Translatable\Translatable;
use Stringable;
use Symfony\Component\PropertyAccess\PropertyAccess;
use Symfony\Component\PropertyAccess\PropertyAccessorInterface;
use Symfony\Component\Uid\AbstractUid;

/**
 * A record as the data API shows it (ContentResources fields): translatable fields as {fr, en, ar}, relations as
 * ids, dates in ATOM format, ULIDs in base 32. Shared by the API and the full export (DataExport).
 */
final readonly class ContentNormalizer
{
    private PropertyAccessorInterface $accessor;

    public function __construct(
        private EntityManagerInterface $entityManager,
        private ServicePages $servicePages,
        private ArticlePages $articlePages,
    ) {
        $this->accessor = PropertyAccess::createPropertyAccessor();
    }

    /**
     * @param array{class: class-string, fields: array<string, array<string, mixed>>} $definition
     * @return array<string, mixed>
     */
    public function normalize(array $definition, object $entity): array
    {
        $translated = [];
        if ($entity instanceof Translatable) {
            /** @var TranslationRepository $repository */
            $repository = $this->entityManager->getRepository(Translation::class);
            $translated = $repository->findTranslations($entity);
        }

        $data = ['id' => self::scalar($this->accessor->getValue($entity, 'id'))];
        foreach ($definition['fields'] as $field => $spec) {
            $value = $this->accessor->isReadable($entity, $field) ? $this->accessor->getValue($entity, $field) : null;
            if ($spec['translatable'] ?? false) {
                $value = [ContentResources::DEFAULT_LOCALE => $value];
                foreach (ContentResources::LOCALES as $locale) {
                    if ($locale !== ContentResources::DEFAULT_LOCALE) {
                        $value[$locale] = $translated[$locale][$field] ?? null;
                    }
                }
            } elseif ($value instanceof Collection || ($spec['type'] === 'refs' && is_iterable($value))) {
                $value = array_values(array_map(fn(object $item) => self::scalar($this->accessor->getValue($item, 'id')), [...$value]));
            } elseif (is_object($value) && !$value instanceof DateTimeInterface && !$value instanceof AbstractUid) {
                $value = self::scalar($this->accessor->getValue($value, 'id'));
            } else {
                $value = self::scalar($value);
            }
            $data[$field] = $value;
        }
        if (!isset($definition['fields']['createdAt'])) {
            foreach (['createdAt', 'updatedAt'] as $field) {
                if ($this->accessor->isReadable($entity, $field) && ($date = $this->accessor->getValue($entity, $field)) instanceof DateTimeInterface) {
                    $data[$field] = $date->format(DateTimeInterface::ATOM);
                }
            }
        }
        // Where to check the result on the site (French page; the others are linked from it)
        $url = match (true) {
            $entity instanceof Service && $entity->getTitle() => $this->servicePages->alternates($entity)[ContentResources::DEFAULT_LOCALE] ?? null,
            $entity instanceof Article && $entity->getTitle() => $this->articlePages->alternates($entity)[ContentResources::DEFAULT_LOCALE] ?? null,
            default => false,
        };
        if ($url !== false) {
            $data['url'] = $url;
        }

        return $data;
    }

    public static function scalar(mixed $value): mixed
    {
        return match (true) {
            $value instanceof DateTimeInterface => $value->format(DateTimeInterface::ATOM),
            $value instanceof AbstractUid => $value->toBase32(),
            $value instanceof Stringable => (string) $value,
            default => $value,
        };
    }
}
