<?php

declare(strict_types=1);

namespace AjroudSoftwares\AdminBundle\Source;

use AjroudSoftwares\AdminBundle\Datagrid\ListQuery;
use AjroudSoftwares\AdminBundle\Resource\ResourceRegistry;
use AjroudSoftwares\AdminBundle\Source\Entity\Source;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HtmlSanitizer\HtmlSanitizerInterface;

/**
 * The sources of a record, for the pages of your site. See docs/how-to/cite-sources.md.
 */
final readonly class Sources
{
    public function __construct(private EntityManagerInterface $manager, private ResourceRegistry $registry, private ListQuery $lists, private HtmlSanitizerInterface $sanitizer)
    {
    }

    /** @return list<Source> by number */
    public function of(object $record): array
    {
        $id = $this->lists->identifierOf($record);
        $names = $this->registry->namesFor($record::class);

        return $id === '' || $names === [] ? [] : $this->manager->getRepository(Source::class)->findBy(['admin' => $names, 'record' => $id], ['number' => 'ASC', 'id' => 'ASC']);
    }

    /** The rich text of a record, cleaned, with its citations as links to "#source-2". */
    public function cite(string $html, object $record): string
    {
        return Citations::link($this->sanitizer->sanitize($html), array_map(static fn (Source $source): int => $source->number, $this->of($record)));
    }
}
