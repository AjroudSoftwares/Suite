<?php

declare(strict_types=1);

namespace AjroudSoftwares\AdminBundle\Publishing;

use AjroudSoftwares\AdminBundle\Config\PublishingRules;
use Psr\Container\ContainerInterface;
use Symfony\Component\Workflow\Definition;
use Symfony\Component\Workflow\StateMachine;
use Symfony\Component\Workflow\Transition;

/**
 * The places and transitions of an admin: the built-in workflow, or a state machine of the app.
 *
 * @internal
 */
final class Workflows
{
    public const string DRAFT = 'draft';
    public const string IN_REVIEW = 'in_review';
    public const string APPROVED = 'approved';
    public const string PUBLISHED = 'published';
    /** Metadata of a transition of the app's workflow: "right: publish". */
    private const string RIGHT = 'right';

    private ?Definition $builtIn = null;

    /** @param ContainerInterface $workflows the app's workflows, by name */
    public function __construct(private readonly ContainerInterface $workflows)
    {
    }

    public function definition(PublishingRules $rules): Definition
    {
        if (!class_exists(StateMachine::class)) {
            throw new \LogicException('$config->publishing() needs a package: run "composer require symfony/workflow".');
        }
        $name = $rules->getWorkflow();
        if ($name === null) {
            return $this->builtIn ??= self::builtIn();
        }
        $workflow = $this->workflows->has($name) ? $this->workflows->get($name) : null;
        if (!$workflow instanceof StateMachine) {
            throw new \LogicException(\sprintf('$config->publishing()->workflow(\'%s\'): framework.workflows has no workflow of this name with "type: state_machine".', $name));
        }
        $unknown = array_diff($rules->livePlaces(), $workflow->getDefinition()->getPlaces());
        if ($unknown !== []) {
            throw new \LogicException(\sprintf('The workflow "%s" has no place "%s".', $name, implode('", "', $unknown)));
        }

        return $workflow->getDefinition();
    }

    /** The place of a new record. */
    public function initial(PublishingRules $rules): string
    {
        return $this->definition($rules)->getInitialPlaces()[0] ?? throw new \LogicException(\sprintf('The workflow "%s" has no initial place.', $rules->getWorkflow()));
    }

    /** What enters or leaves a public place needs the right to publish; so does what the app's metadata says, and every built-in transition but "submit". */
    public function needsPublishRight(PublishingRules $rules, Transition $transition): bool
    {
        if ($rules->reaches([...$transition->getFroms(), ...$transition->getTos()])) {
            return true;
        }

        return $rules->getWorkflow() === null
            ? $transition->getName() !== 'submit'
            : $this->definition($rules)->getMetadataStore()->getMetadata(self::RIGHT, $transition) === 'publish';
    }

    /**
     * Where a record goes back to when an approval no longer holds; null when this place is not an approval. An
     * approval is a place that only the right to publish leads to, on the way to a public one.
     */
    public function beforeApproval(PublishingRules $rules, string $place): ?string
    {
        for ($seen = []; $this->isApproval($rules, $place); $seen[] = $place) {
            $froms = array_merge(...array_map(static fn (Transition $t): array => self::names($t->getFroms()), $this->into($rules, $place)));
            $froms = array_filter($froms, static fn (string $from): bool => !$rules->isLive($from) && !\in_array($from, $seen, true));
            // Straight to a place where people work, else through an earlier approval.
            $from = array_find($froms, fn (string $from): bool => !$this->isApproval($rules, $from)) ?? array_first($froms);
            if ($from === null) {
                return $this->initial($rules);
            }
            $place = $from;
        }

        return $seen !== [] ? $place : null;
    }

    /** @return list<string> names of the transitions that put a record online */
    public function publishing(PublishingRules $rules): array
    {
        $transitions = array_filter($this->definition($rules)->getTransitions(), static fn (Transition $t): bool => $rules->reaches($t->getTos()));

        return array_values(array_unique(array_map(static fn (Transition $t): string => $t->getName(), $transitions)));
    }

    /** The place "submit" leads to from here, for those who may only edit; null when there is none. */
    public function submitted(PublishingRules $rules, string $place): ?string
    {
        $submit = array_find($this->definition($rules)->getTransitions(), fn (Transition $t): bool => $t->getName() === Transitions::SUBMIT
            && \in_array($place, $t->getFroms(), true) && !$this->needsPublishRight($rules, $t));

        return $submit !== null ? self::names($submit->getTos())[0] ?? null : null;
    }

    private function isApproval(PublishingRules $rules, string $place): bool
    {
        $into = $this->into($rules, $place);

        return !$rules->isLive($place) && $place !== $this->initial($rules)
            && array_all($into, fn (Transition $t): bool => $this->needsPublishRight($rules, $t))
            && array_any($into, static fn (Transition $t): bool => !$rules->reaches($t->getFroms()))
            && array_any($this->definition($rules)->getTransitions(), fn (Transition $t): bool => \in_array($place, $t->getFroms(), true) && $this->needsPublishRight($rules, $t));
    }

    /**
     * @param array<mixed> $places
     *
     * @return list<string>
     */
    private static function names(array $places): array
    {
        return array_values(array_filter($places, \is_string(...)));
    }

    /** @return list<Transition> */
    private function into(PublishingRules $rules, string $place): array
    {
        return array_values(array_filter($this->definition($rules)->getTransitions(), static fn (Transition $t): bool => \in_array($place, $t->getTos(), true)));
    }

    private static function builtIn(): Definition
    {
        $transitions = [];
        foreach ([
            ['submit', [self::DRAFT], self::IN_REVIEW],
            ['approve', [self::IN_REVIEW], self::APPROVED],
            ['publish', [self::DRAFT, self::IN_REVIEW, self::APPROVED], self::PUBLISHED],
            ['request_changes', [self::IN_REVIEW, self::APPROVED], self::DRAFT],
            ['unpublish', [self::PUBLISHED], self::DRAFT],
        ] as [$name, $froms, $to]) {
            foreach ($froms as $from) {
                $transitions[] = new Transition($name, $from, $to);
            }
        }

        return new Definition([self::DRAFT, self::IN_REVIEW, self::APPROVED, self::PUBLISHED], $transitions, self::DRAFT);
    }
}
