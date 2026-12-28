<?php

declare(strict_types=1);

namespace AjroudSoftwares\AdminBundle\Search;

use AjroudSoftwares\AdminBundle\Block\Blocks;
use AjroudSoftwares\AdminBundle\Config\SearchRules;
use AjroudSoftwares\AdminBundle\Datagrid\ListQuery;
use AjroudSoftwares\AdminBundle\Field\Field;
use AjroudSoftwares\AdminBundle\Field\FieldType;
use AjroudSoftwares\AdminBundle\Form\TranslationFields;
use AjroudSoftwares\AdminBundle\Publishing\Publications;
use AjroudSoftwares\AdminBundle\Resource\AdminResource;
use AjroudSoftwares\AdminBundle\Resource\ResourceRegistry;
use Doctrine\ORM\Query;
use Symfony\Component\PropertyAccess\PropertyAccessorInterface;

/**
 * Gives the search engine the public texts of the records, language by language, and takes back the others.
 *
 * @internal
 */
final readonly class SearchIndexer
{
    private const int BATCH = 200;

    public function __construct(
        private SearchEngine $engine,
        private SearchQueue $queue,
        private ResourceRegistry $registry,
        private ListQuery $lists,
        private TranslationFields $translations,
        private PropertyAccessorInterface $properties,
        private ?Publications $publications = null,
    ) {
    }

    /** @return non-empty-list<string> */
    public function locales(): array
    {
        return [$this->translations->defaultLocale(), ...$this->translations->otherLocales()];
    }

    public static function index(AdminResource $resource, string $locale): string
    {
        return str_replace('-', '_', $resource->name() . '_' . $locale);
    }

    /** Sends what waits in the queue. */
    public function sync(): int
    {
        $count = 0;
        do {
            [$records, $last] = $this->queue->next(self::BATCH);
            foreach ($records as $admin => $ids) {
                if ($this->registry->has($admin) && $this->registry->get($admin)->config->getSiteSearch() !== null) {
                    $this->send($this->registry->get($admin), $ids);
                    $count += \count($ids);
                }
            }
            $this->queue->done($last);
        } while ($last > 0);

        return $count;
    }

    /** Fills the indexes of an admin from nothing. */
    public function rebuild(AdminResource $resource): int
    {
        $rules = self::rules($resource);
        foreach ($this->locales() as $locale) {
            $this->engine->configure(self::index($resource, $locale), $rules->fields, $locale);
            $this->engine->clear(self::index($resource, $locale));
        }
        $manager = $this->lists->manager($resource);
        $id = $manager->getClassMetadata($resource->metadata->entity)->getSingleIdentifierFieldName();
        $ids = $manager->createQueryBuilder()->select("r.$id")->from($resource->metadata->entity, 'r')->orderBy("r.$id")->getQuery()->getSingleColumnResult();
        foreach (array_chunk(array_map(static fn (mixed $value): string => \is_scalar($value) || $value instanceof \Stringable ? (string) $value : '', $ids), self::BATCH) as $batch) {
            $this->send($resource, $batch);
            $manager->clear(); // memory
        }

        return \count($ids);
    }

    /** Whether visitors may read the record in this language. */
    public function isPublic(AdminResource $resource, object $record, string $locale): bool
    {
        $visible = self::rules($resource)->visible;

        return ($resource->config->getPublishing() === null || $this->publications?->isLive($record, $locale) === true)
            && ($visible === null || $visible($record, $locale));
    }

    /**
     * Records with these ids, by id, read again from the database.
     *
     * @param list<string> $ids
     *
     * @return array<array-key, object>
     */
    public function load(AdminResource $resource, array $ids): array
    {
        $manager = $this->lists->manager($resource);
        $id = $manager->getClassMetadata($resource->metadata->entity)->getSingleIdentifierFieldName();
        $query = $manager->createQueryBuilder()->select('r')->from($resource->metadata->entity, 'r')->where("r.$id IN (:ids)")->setParameter('ids', $ids)->getQuery();
        $records = [];
        foreach ((array) $query->setHint(Query::HINT_REFRESH, true)->getResult() as $record) {
            \assert(\is_object($record));
            $records[$this->lists->identifierValue($resource, $record)] = $record;
        }

        return $records;
    }

    /** @param list<string> $ids */
    private function send(AdminResource $resource, array $ids): void
    {
        $this->translations->prepare(); // columns hold the main language, whatever the page showed
        $records = $this->load($resource, $ids);
        $texts = [];
        foreach ($records as $id => $record) {
            $translations = $this->translations->load($record);
            foreach ($this->locales() as $locale) {
                if ($this->isPublic($resource, $record, $locale)) {
                    $texts[$locale][$id] = $this->texts($resource, $record, $translations[$locale] ?? []);
                }
            }
        }
        foreach ($this->locales() as $locale) {
            $public = $texts[$locale] ?? [];
            $others = array_values(array_filter($ids, static fn (string $id): bool => !isset($public[$id])));
            if ($others !== []) {
                $this->engine->remove(self::index($resource, $locale), $others);
            }
            if ($public !== []) {
                $this->engine->put(self::index($resource, $locale), $public);
            }
        }
    }

    /**
     * @param array<string, ?string> $translations what is not translated is searched as the site shows it, in the main language
     *
     * @return array<string, string>
     */
    private function texts(AdminResource $resource, object $record, array $translations): array
    {
        $texts = [];
        foreach (self::rules($resource)->fields as $name) {
            $field = $resource->field($name) ?? throw new \LogicException(\sprintf('$config->siteSearch() of the admin "%s" names "%s", which is not one of its fields.', $resource->name(), $name));
            $value = $translations[$name] ?? null;
            $texts[$name] = self::plain($field, $value !== null && $value !== '' ? $value : $this->properties->getValue($record, $name));
        }

        return $texts;
    }

    private static function plain(Field $field, mixed $value): string
    {
        if (\is_array($value)) {
            return implode(', ', array_filter($value, \is_scalar(...)));
        }
        $text = \is_scalar($value) || $value instanceof \Stringable ? (string) $value : '';
        $text = match ($field->type) {
            FieldType::RichText => html_entity_decode(strip_tags((string) preg_replace('#<(?:/(?:p|h[1-6]|li|blockquote|pre)|br|hr)\b[^>]*>#i', "\n", $text)), \ENT_QUOTES | \ENT_HTML5),
            FieldType::Blocks => Blocks::plainText($text),
            default => $text,
        };

        return self::clean((string) preg_replace('/\[\^\d+\]/', '', $text)); // without the marks of citations
    }

    /** Without what a reader does not see and an engine may take for a part of a word, such as direction marks pasted with Arabic text. */
    public static function clean(string $text): string
    {
        return trim((string) preg_replace(['/[\x{200E}\x{200F}\x{202A}-\x{202E}\x{2060}\x{2066}-\x{2069}\x{FEFF}\x{AD}\x{E000}\x{E001}]/u', '/[\h\x{200B}]+/u', '/\s*\n\s*/'], ['', ' ', "\n"], $text));
    }

    private static function rules(AdminResource $resource): SearchRules
    {
        return $resource->config->getSiteSearch() ?? throw new \LogicException(\sprintf('Admin "%s" does not call $config->siteSearch().', $resource->name()));
    }
}
