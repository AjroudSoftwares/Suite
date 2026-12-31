<?php

declare(strict_types=1);

namespace AjroudSoftwares\AdminBundle\Publishing;

use AjroudSoftwares\AdminBundle\Config\PublishingRules;
use AjroudSoftwares\AdminBundle\Datagrid\ListQuery;
use AjroudSoftwares\AdminBundle\Form\TranslationFields;
use AjroudSoftwares\AdminBundle\Resource\AdminResource;
use AjroudSoftwares\AdminBundle\Source\SourceCheck;
use AjroudSoftwares\AdminBundle\Upload\RecordFiles;
use Symfony\Component\Validator\Validator\ValidatorInterface;
use Symfony\Component\Workflow\StateMachine;
use Symfony\Component\Workflow\Transition;
use Symfony\Component\Workflow\TransitionBlocker;
use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Moves a record from one state to another, in one language: rights, guards of the app, validation before it becomes
 * public, and the admin's save hooks.
 *
 * @internal
 */
final readonly class Transitions
{
    /** Validation group checked, besides the default one, before a record becomes public. */
    public const string GROUP = 'publish';
    /** The one transition AI apps can make. */
    public const string SUBMIT = 'submit';

    public function __construct(
        private Workflows $workflows,
        private RecordStates $states,
        private PublishRight $right,
        private ListQuery $lists,
        private TranslationFields $translations,
        private ValidatorInterface $validator,
        private TranslatorInterface $translator,
        private EventDispatcherInterface $dispatcher,
        private RevisionRecorder $revisions,
        private RecordFiles $files,
        private ReviewNotes $notes,
        private ?SourceCheck $sources = null,
    ) {
    }

    /** @return list<string> names of the transitions the current user can make now */
    public function available(AdminResource $resource, object $record, string $locale): array
    {
        if (!$this->hasText($resource, $record, $locale)) {
            return [];
        }
        $rules = self::rules($resource);
        $names = array_map(
            static fn (Transition $transition): string => $transition->getName(),
            array_filter($this->machine($resource, $locale)->getEnabledTransitions($record), fn (Transition $t): bool => $this->allows($resource, $rules, $t)),
        );

        return array_values(array_unique($names));
    }

    /** Whether the workflow has this transition and it does not need the right to publish. */
    public function isOpenToAll(AdminResource $resource, string $name): bool
    {
        $rules = self::rules($resource);
        $transitions = array_filter($this->workflows->definition($rules)->getTransitions(), static fn (Transition $t): bool => $t->getName() === $name);

        return $transitions !== [] && !array_any($transitions, fn (Transition $t): bool => $this->workflows->needsPublishRight($rules, $t));
    }

    /** @return non-empty-list<string> languages with a state of their own */
    public function locales(AdminResource $resource): array
    {
        return $this->states->locales(self::rules($resource));
    }

    /** @return list<string> names of the transitions that put a record online or take it off */
    public function schedulable(AdminResource $resource): array
    {
        $rules = self::rules($resource);
        $transitions = array_filter($this->workflows->definition($rules)->getTransitions(), static fn (Transition $t): bool => $rules->reaches($t->getTos()) !== $rules->reaches($t->getFroms()));

        return array_values(array_unique(array_map(static fn (Transition $t): string => $t->getName(), $transitions)));
    }

    /**
     * @param string|null $plannedBy who planned it, with the right to; null to check the current user
     *
     * @throws TransitionRefused
     */
    public function apply(AdminResource $resource, object $record, string $name, string $locale, ?string $plannedBy = null): void
    {
        $rules = self::rules($resource);
        if (!\in_array($locale, $this->states->locales($rules), true)) {
            throw new TransitionRefused($this->translator->trans('publishing.error.language', ['%locale%' => $locale], 'AjroudAdmin'));
        }
        $machine = $this->machine($resource, $locale);
        $transition = $machine->getEnabledTransition($record, $name);
        if ($transition === null) {
            throw new TransitionRefused($this->blockers($machine, $record, $name));
        }
        if ($plannedBy === null && !$this->allows($resource, $rules, $transition)) {
            throw new TransitionRefused($this->translator->trans('publishing.error.right', [], 'AjroudAdmin'));
        }
        if (!$this->hasText($resource, $record, $locale)) {
            throw new TransitionRefused($this->translator->trans('publishing.error.no_text', ['%locale%' => strtoupper($locale)], 'AjroudAdmin'));
        }
        if ($rules->reaches($transition->getTos())) {
            $this->validate($resource, $record, $locale);
        }
        $hooks = [$resource->admin, ...array_values($resource->extensions)];
        $manager = $this->lists->manager($resource);
        $note = $rules->isPerLanguage() ? $name . ':' . $locale : $name;
        $this->revisions->remember($resource, $record);
        $released = [];
        $manager->wrapInTransaction(function () use ($manager, $machine, $rules, $transition, $resource, $record, $name, $locale, $note, $hooks, $plannedBy, &$released): void {
            $machine->apply($record, $name, ['locale' => $locale]);
            foreach ($hooks as $hook) {
                $hook->beforeSave($record, false);
            }
            $manager->flush();
            $this->notes->settle($resource, $record, $locale, $rules->reaches($transition->getTos()));
            $released = $this->revisions->record($resource, $record, RevisionRecorder::TRANSITION, $note, username: $plannedBy);
        });
        $this->files->deleteUnused($released);
        foreach ($hooks as $hook) {
            $hook->afterSave($record, false);
        }
    }

    /** Whether the record has a text in this language; always in the main one. */
    public function hasText(AdminResource $resource, object $record, string $locale): bool
    {
        return $locale === $this->translations->defaultLocale()
            || array_any($this->translations->load($record)[$locale] ?? [], static fn (?string $text): bool => $text !== null && trim($text) !== '');
    }

    private function allows(AdminResource $resource, PublishingRules $rules, Transition $transition): bool
    {
        return $this->workflows->needsPublishRight($rules, $transition) ? $this->right->mayPublish($resource) : $this->right->mayEdit($resource);
    }

    private function machine(AdminResource $resource, string $locale): StateMachine
    {
        $rules = self::rules($resource);
        $name = $rules->getWorkflow() ?? 'admin_' . str_replace('-', '_', $resource->name());

        return new StateMachine($this->workflows->definition($rules), new RecordMarkingStore($this->states, $resource, $locale), $this->dispatcher, $name);
    }

    private function validate(AdminResource $resource, object $record, string $locale): void
    {
        $messages = $this->sources?->problems($resource, $record, $locale) ?? [];
        foreach ($this->validator->validate($record, null, ['Default', self::GROUP]) as $violation) {
            $messages[] = ($violation->getPropertyPath() !== '' ? $violation->getPropertyPath() . ': ' : '') . $violation->getMessage();
        }
        if ($messages !== []) {
            throw new TransitionRefused($this->translator->trans('publishing.error.invalid', ['%errors%' => implode(' ', $messages)], 'AjroudAdmin'));
        }
    }

    private function blockers(StateMachine $machine, object $record, string $name): string
    {
        $messages = [];
        if (array_any($machine->getDefinition()->getTransitions(), static fn (Transition $t): bool => $t->getName() === $name)) {
            foreach ($machine->buildTransitionBlockerList($record, $name) as $blocker) {
                if ($blocker->getCode() !== TransitionBlocker::BLOCKED_BY_MARKING) {
                    $messages[] = $blocker->getMessage();
                }
            }
        }

        return $messages !== [] ? implode(' ', $messages) : $this->translator->trans('publishing.error.state', [], 'AjroudAdmin');
    }

    private static function rules(AdminResource $resource): PublishingRules
    {
        return $resource->config->getPublishing() ?? throw new \LogicException(\sprintf('Admin "%s" does not call $config->publishing().', $resource->name()));
    }
}
