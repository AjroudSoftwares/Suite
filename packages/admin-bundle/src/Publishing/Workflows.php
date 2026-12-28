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
