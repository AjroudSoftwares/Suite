<?php

declare(strict_types=1);

namespace AjroudSoftwares\AdminBundle\Command;

use AjroudSoftwares\AdminBundle\Datagrid\ListQuery;
use AjroudSoftwares\AdminBundle\Form\TranslationFields;
use AjroudSoftwares\AdminBundle\Publishing\RecordStates;
use AjroudSoftwares\AdminBundle\Publishing\Transitions;
use AjroudSoftwares\AdminBundle\Resource\ResourceRegistry;
use Symfony\Component\Console\Attribute\Argument;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * For content that existed before perLanguage(): gives each translation the state of its record. Can run again.
 *
 * @internal
 */
#[AsCommand('admin:publishing:init', 'Give the existing translations of an admin the state of their record (once, after turning on perLanguage())')]
final readonly class PublishingInitCommand
{
    public function __construct(
        private ResourceRegistry $registry,
        private ListQuery $lists,
        private RecordStates $states,
        private Transitions $transitions,
        private TranslationFields $translations,
    ) {
    }

    public function __invoke(SymfonyStyle $io, #[Argument('Admin name, as in the URL (e.g. "article")')] string $admin): int
    {
        $rules = $this->registry->has($admin) ? $this->registry->get($admin)->config->getPublishing() : null;
        if ($rules?->isPerLanguage() !== true) {
            $io->error(\sprintf('No admin "%s" calls $config->publishing()->perLanguage().', $admin));

            return 1;
        }
        $this->translations->prepare();
        $resource = $this->registry->get($admin);
        $manager = $this->lists->manager($resource);
        $done = 0;
        // Every record, also those outside the admin's scope: the site may show them.
        foreach ($manager->createQueryBuilder()->select('r')->from($resource->metadata->entity, 'r')->getQuery()->toIterable() as $record) {
            \assert(\is_object($record));
            $places = $this->states->places($resource, $record);
            $main = (string) array_key_first($places);
            $first = $this->states->place($resource, $record, $main);
            foreach (array_keys($places) as $locale) {
                if ($locale !== $main && !$this->states->has($resource, $record, $locale) && $this->transitions->hasText($resource, $record, $locale)) {
                    $this->states->set($resource, $record, $locale, $first);
                    ++$done;
                }
            }
            $manager->detach($record);
        }
        $io->success(\sprintf('%d translations now have the state of their record.', $done));

        return 0;
    }
}
