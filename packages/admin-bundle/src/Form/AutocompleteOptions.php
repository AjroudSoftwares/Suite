<?php

declare(strict_types=1);

namespace AjroudSoftwares\AdminBundle\Form;

use AjroudSoftwares\AdminBundle\Config\Action;
use AjroudSoftwares\AdminBundle\Datagrid\ListQuery;
use AjroudSoftwares\AdminBundle\Field\Field;
use AjroudSoftwares\AdminBundle\Resource\ResourceRegistry;
use AjroudSoftwares\AdminBundle\Twig\ValueFormatter;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/**
 * Options of AutocompleteType for a relation field: the search URL of the target's admin, and how records are found
 * (within that admin's scope), identified and labelled.
 *
 * @internal
 */
final readonly class AutocompleteOptions
{
    public function __construct(
        private ResourceRegistry $registry,
        private ListQuery $lists,
        private UrlGeneratorInterface $urls,
        private ValueFormatter $formatter,
    ) {
    }

    /** @return array<string, mixed> */
    public function for(Field $field): array
    {
        $target = $field->getTargetEntity();
        $metadata = $target !== null ? $this->registry->forEntity($target) : null;
        if ($metadata === null) {
            throw new \LogicException(\sprintf('Field "%s" uses autocomplete(), which needs an admin for %s.', $field->name, $target ?? 'its target entity'));
        }
        $name = $metadata->name;

        return [
            'url' => $this->urls->generate($metadata->routeName(Action::Autocomplete)),
            'multiple' => $field->isMultiple(),
            'loader' => fn (string $id): ?object => $this->lists->find($this->registry->get($name), $id),
            'identify' => fn (object $record): string => $this->lists->identifierValue($this->registry->get($name), $record),
            'label_of' => $this->formatter->record(...),
        ];
    }
}
