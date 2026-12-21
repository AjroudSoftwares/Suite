<?php

declare(strict_types=1);

namespace App\Service;

use Doctrine\ORM\EntityManagerInterface;
use Gedmo\Translatable\Entity\Translation;
use Gedmo\Translatable\TranslatableListener;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Translated content (services, projects, articles, announcements…) that is missing a language.
 * The default language lives in the entity's own table, the others in the Gedmo translation table.
 */
final readonly class TranslationReport
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        #[Autowire(service: 'stof_doctrine_extensions.listener.translatable')]
        private TranslatableListener $translatable,
        /** @var list<string> */
        #[Autowire('%app.site_locales%')]
        private array $locales,
        #[Autowire('%kernel.default_locale%')]
        private string $defaultLocale,
    ) {
    }

    /**
     * @return list<array{class: class-string, id: int, label: string, missing: array<string, list<string>>, parents: list<array{class-string, int}>}>
     *         missing: locale => fields
     */
    public function missing(): array
    {
        $rows = [];
        foreach ($this->translatableClasses() as $class => $fields) {
            $metadata = $this->entityManager->getClassMetadata($class);
            $parents = array_values(array_filter(
                $metadata->getAssociationNames(),
                static fn(string $name) => $metadata->isSingleValuedAssociation($name) && $metadata->isAssociationWithSingleJoinColumn($name),
            ));

            // Scalar results: entities are not loaded, so Gedmo does not swap in the visitor's language.
            $select = array_merge(['e.id'], array_map(static fn($f) => "e.$f", $fields), array_map(static fn($p) => "IDENTITY(e.$p) AS $p", $parents));
            $items = $this->entityManager->createQuery('SELECT ' . implode(', ', $select) . " FROM $class e ORDER BY e.id")->getArrayResult();
            if ($items === []) {
                continue;
            }

            $translations = [];
            foreach ($this->entityManager->createQuery('SELECT t.foreignKey, t.field, t.locale, t.content FROM ' . Translation::class . ' t WHERE t.objectClass = :class')
                ->setParameter('class', $class)
                ->getArrayResult() as $t) {
                $translations[$t['foreignKey']][$t['locale']][$t['field']] = $t['content'];
            }

            foreach ($items as $item) {
                $missing = [];
                foreach ($fields as $field) {
                    $values = [$this->defaultLocale => $item[$field]];
                    foreach ($this->locales as $locale) {
                        if ($locale !== $this->defaultLocale) {
                            $values[$locale] = $translations[(string) $item['id']][$locale][$field] ?? null;
                        }
                    }
                    $filled = array_map(self::filled(...), $values);
                    if (!in_array(true, $filled, true)) {
                        continue; // field not used at all
                    }
                    foreach ($filled as $locale => $isFilled) {
                        if (!$isFilled) {
                            $missing[$locale][] = $field;
                        }
                    }
                }
                if ($missing !== []) {
                    ksort($missing);
                    $label = '';
                    foreach ($fields as $field) {
                        $label = $label ?: trim(strip_tags((string) (is_scalar($item[$field]) ? $item[$field] : '')));
                    }
                    $rows[] = [
                        'class' => $class,
                        'id' => (int) $item['id'],
                        'label' => mb_strimwidth($label, 0, 80, '…'),
                        'missing' => $missing,
                        'parents' => array_values(array_filter(array_map(
                            static fn(string $p) => $item[$p] === null ? null : [$metadata->getAssociationTargetClass($p), (int) $item[$p]],
                            $parents,
                        ))),
                    ];
                }
            }
        }

        return $rows;
    }

    /** @return array<class-string, list<string>> */
    private function translatableClasses(): array
    {
        $classes = [];
        foreach ($this->entityManager->getMetadataFactory()->getAllMetadata() as $metadata) {
            if ($metadata->isMappedSuperclass || $metadata->isEmbeddedClass || $metadata->getReflectionClass()->isAbstract()) {
                continue;
            }
            $fields = $this->translatable->getConfiguration($this->entityManager, $metadata->getName())['fields'] ?? [];
            if ($fields !== []) {
                $classes[$metadata->getName()] = array_values($fields);
            }
        }
        ksort($classes);

        return $classes;
    }

    private static function filled(mixed $value): bool
    {
        return is_array($value) ? $value !== [] : trim(strip_tags((string) $value)) !== '';
    }
}
