<?php

declare(strict_types=1);

namespace AjroudSoftwares\AdminBundle\Twig;

use AjroudSoftwares\AdminBundle\Change\Entity\HeldChange;
use AjroudSoftwares\AdminBundle\Change\HeldChanges;
use AjroudSoftwares\AdminBundle\Config\Action;
use AjroudSoftwares\AdminBundle\Datagrid\ListQuery;
use AjroudSoftwares\AdminBundle\Publishing\ApprovalGuard;
use AjroudSoftwares\AdminBundle\Publishing\Entity\PlannedTransition;
use AjroudSoftwares\AdminBundle\Publishing\Entity\Revision;
use AjroudSoftwares\AdminBundle\Publishing\PlaceLabels;
use AjroudSoftwares\AdminBundle\Publishing\PublishRight;
use AjroudSoftwares\AdminBundle\Publishing\RecordStates;
use AjroudSoftwares\AdminBundle\Publishing\ReviewNotes;
use AjroudSoftwares\AdminBundle\Publishing\RevisionRecorder;
use AjroudSoftwares\AdminBundle\Publishing\Schedules;
use AjroudSoftwares\AdminBundle\Publishing\Snapshots;
use AjroudSoftwares\AdminBundle\Publishing\Transitions;
use AjroudSoftwares\AdminBundle\Resource\AdminResource;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;
use Symfony\Contracts\Translation\TranslatorInterface;
use Twig\Extension\AbstractExtension;
use Twig\TwigFunction;

/**
 * Twig functions of the publishing module. They exist, and answer "nothing", when the module is off.
 *
 * @internal
 */
final class PublishingExtension extends AbstractExtension
{
    public function __construct(
        private readonly ListQuery $lists,
        private readonly LabelTranslator $texts,
        private readonly ValueFormatter $formatter,
        private readonly UrlGeneratorInterface $urls,
        private readonly AuthorizationCheckerInterface $authorization,
        private readonly TranslatorInterface $translator,
        private readonly ?RecordStates $states = null,
        private readonly ?Transitions $transitions = null,
        private readonly ?PlaceLabels $labels = null,
        private readonly ?PublishRight $right = null,
        private readonly ?HeldChanges $held = null,
        private readonly ?Schedules $schedules = null,
        private readonly ?ReviewNotes $notes = null,
    ) {
    }

    public function getFunctions(): array
    {
        return [
            new TwigFunction('admin_states', $this->states(...)),
            new TwigFunction('admin_transitions', $this->transitions(...)),
            new TwigFunction('admin_held_changes', $this->heldChanges(...)),
            new TwigFunction('admin_schedule', $this->schedule(...)),
            new TwigFunction('admin_input_labels', $this->inputs(...)),
            new TwigFunction('admin_revision_event', $this->revisionEvent(...)),
            new TwigFunction('admin_revision_fields', $this->revisionFields(...)),
        ];
    }

    /**
     * State of a record in each language, the main one first.
     *
     * @param bool $texts also tell which languages have a text and who ended an approval (for one record, not for a list)
     *
     * @return list<array{locale: string, place: string, label: string, color: string, live: bool, text: bool, returned: array{by: string, at: \DateTimeImmutable}|null}>
     */
    public function states(AdminResource $resource, object $record, bool $texts = false): array
    {
        $rules = $resource->config->getPublishing();
        if ($rules === null || $this->states === null || $this->labels === null) {
            return [];
        }
        $choices = (array) $resource->field($rules->field)?->getChoices();
        $notes = $texts ? $this->notes?->of($resource, $record) ?? [] : [];
        $states = [];
        foreach ($this->states->places($resource, $record) as $locale => $place) {
            $live = $rules->isLive($place);
            $states[] = [
                'locale' => $locale,
                'place' => $place,
                'label' => $choices[$place] ?? $this->labels->label($place),
                'color' => $this->labels->color($place, $live),
                'live' => $live,
                'returned' => isset($notes[$locale]) ? ['by' => ApprovalGuard::author($notes[$locale]->username, $notes[$locale]->error), 'at' => $notes[$locale]->dueAt] : null,
                'text' => !$texts || $live || $this->transitions?->hasText($resource, $record, $locale) === true,
            ];
        }

        return $states;
    }

    /** @return list<array{name: string, label: string, style: string}> what the user can do with a record in a language */
    public function transitions(AdminResource $resource, object $record, string $locale): array
    {
        return $resource->config->getPublishing() === null || $this->transitions === null ? [] : array_map(
            fn (string $name): array => ['name' => $name, 'label' => $this->labels?->transition($name) ?? $name, 'style' => $this->labels?->style($name) ?? 'secondary'],
            $this->transitions->available($resource, $record, $locale),
        );
    }

    /**
     * Changes that wait for someone who may publish, only given to them: those of one record, or of the whole admin.
     *
     * @return list<array{change: HeldChange, item: string, fields: list<string>, url: ?string}>
     */
    public function heldChanges(AdminResource $resource, ?object $record = null): array
    {
        if ($resource->config->getPublishing() === null || $this->right?->mayPublish($resource) !== true) {
            return [];
        }

        $rows = [];
        foreach ($this->held?->latest(20, $resource->name(), $record !== null ? $this->lists->identifierValue($resource, $record) : null) ?? [] as $change) {
            $changed = $change->record === null ? null : $this->lists->find($resource, $change->record);
            $rows[] = [
                'change' => $change,
                'item' => $changed !== null ? $this->formatter->record($changed) : $this->texts->resource($resource->metadata, true),
                'fields' => $this->inputs($resource, array_keys($change->values)),
                'url' => match (true) {
                    $changed !== null => $this->url($resource, Action::Edit, ['id' => $change->record, HeldChanges::PARAMETER => $change->getId()]),
                    $change->record === null => $this->url($resource, Action::New, [HeldChanges::PARAMETER => $change->getId()]),
                    default => null, // deleted since
                },
            ];
        }

        return $rows;
    }

    /**
     * What is planned for a record, and what may be; null for those who may not publish.
     *
     * @return array{rows: list<array{planned: PlannedTransition, label: string}>, transitions: array<string, string>, zone: string}|null
     */
    public function schedule(AdminResource $resource, object $record): ?array
    {
        if ($resource->config->getPublishing()?->isSchedulable() !== true || $this->right?->mayPublish($resource) !== true) {
            return null;
        }
        $transitions = $this->transitions?->schedulable($resource) ?? [];

        return [
            'rows' => array_map(
                fn (PlannedTransition $planned): array => ['planned' => $planned, 'label' => $this->labels?->transition($planned->transition) ?? $planned->transition],
                $this->schedules?->of($resource->name(), $this->lists->identifierValue($resource, $record)) ?? [],
            ),
            'transitions' => array_combine($transitions, array_map(fn (string $name): string => $this->labels?->transition($name) ?? $name, $transitions)),
            'zone' => date_default_timezone_get(),
        ];
    }

    /** How a version came to be: "Import", "Publish (AR)". */
    public function revisionEvent(AdminResource $resource, Revision $revision): string
    {
        $note = (string) $revision->note;
        if ($revision->event === RevisionRecorder::TRANSITION) {
            [$name, $locale] = explode(':', $note, 2) + [1 => ''];

            return ($this->labels?->transition($name) ?? $name) . ($locale !== '' ? ' (' . strtoupper($locale) . ')' : '');
        }
        if ($revision->event === RevisionRecorder::CODE && $note !== '') {
            return $note;
        }
        $label = $revision->event === RevisionRecorder::ACTION ? $resource->metadata->action($note)?->label : null;
        $event = $revision->event === RevisionRecorder::OUTSIDE && $revision->changed === [] ? 'first' : $revision->event;

        return $this->translator->trans('publishing.event.' . $event, ['%note%' => $label !== null ? $this->texts->text($label) : $note], 'AjroudAdmin');
    }

    /** @return list<string> labels of the fields a version changed */
    public function revisionFields(AdminResource $resource, Revision $revision): array
    {
        return $this->inputs($resource, array_values(array_filter($revision->changed, static fn (string $input): bool => $input !== Snapshots::STATES)));
    }

    /**
     * Labels of form inputs: "Title (AR)" for "title__ar".
     *
     * @param list<string> $inputs
     *
     * @return list<string>
     */
    public function inputs(AdminResource $resource, array $inputs): array
    {
        return array_map(fn (string $input): string => $this->texts->input($resource, $input), $inputs);
    }

    /** @param array<string, mixed> $parameters */
    private function url(AdminResource $resource, Action $action, array $parameters): ?string
    {
        return $this->authorization->isGranted($resource->metadata->attribute($action)) ? $this->urls->generate($resource->metadata->routeName($action), $parameters) : null;
    }
}
