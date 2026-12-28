<?php

declare(strict_types=1);

namespace AjroudSoftwares\AdminBundle\Publishing;

use AjroudSoftwares\AdminBundle\Form\TranslationFields;
use AjroudSoftwares\AdminBundle\Resource\AdminResource;
use AjroudSoftwares\AdminBundle\Resource\ResourceRegistry;
use Doctrine\ORM\QueryBuilder;

/**
 * What the public pages of your site may show: records that are published, in the visitor's language. Your queries and
 * controllers must ask it; nothing hides a draft by itself. See docs/how-to/publish-content.md.
 */
final readonly class Publications
{
    public function __construct(
        private ResourceRegistry $registry,
        private RecordStates $states,
        private LiveCondition $condition,
        private TranslationFields $translations,
    ) {
    }

    /**
     * Keeps only the records that are public.
     *
     * @param string      $alias  alias of the records in the query
     * @param string|null $locale the visitor's language; null: the main one
     */
    public function onlyLive(QueryBuilder $query, string $alias, ?string $locale = null): QueryBuilder
    {
        $class = array_combine($query->getRootAliases(), $query->getRootEntities())[$alias] ?? null;
        if ($class === null) {
            throw new \InvalidArgumentException(\sprintf('"%s" is not a root alias of the query.', $alias));
        }
        $resource = $this->resource($class);
        $rules = $resource->config->getPublishing() ?? throw new \LogicException('Unreachable: resource() checks it.');

        return $query->andWhere($this->condition->in($query, $alias, $this->registry->classMetadata($class), $rules, $rules->livePlaces(), $locale ?? $this->translations->defaultLocale()));
    }

    /** @param string|null $locale the visitor's language; null: the main one */
    public function isLive(object $record, ?string $locale = null): bool
    {
        $resource = $this->resource($record::class);
        $locale = $locale === null || $resource->config->getPublishing()?->isPerLanguage() !== true ? $this->translations->defaultLocale() : $locale;

        return \in_array($locale, $this->states->live($resource, $record), true);
    }

    /**
     * Languages in which the record is public, for hreflang links and the language menu. Without perLanguage(), every
     * content language, or none.
     *
     * @return list<string>
     */
    public function liveLanguages(object $record): array
    {
        $resource = $this->resource($record::class);
        $live = $this->states->live($resource, $record);

        return $live !== [] && $resource->config->getPublishing()?->isPerLanguage() !== true
            ? [$this->translations->defaultLocale(), ...$this->translations->otherLocales()]
            : $live;
    }

    /**
     * The admin that publishes this class: the first one that calls publishing().
     *
     * @param class-string $class
     */
    private function resource(string $class): AdminResource
    {
        foreach ($this->registry->namesFor($class) as $name) {
            $resource = $this->registry->get($name);
            if ($resource->config->getPublishing() !== null) {
                return $resource;
            }
        }

        throw new \LogicException(\sprintf('No admin of %s calls $config->publishing().', $class));
    }
}
