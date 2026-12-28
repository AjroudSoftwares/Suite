<?php

declare(strict_types=1);

namespace AjroudSoftwares\AdminBundle\Tests\Unit;

use AjroudSoftwares\AdminBundle\Config\PublishingRules;
use AjroudSoftwares\AdminBundle\Publishing\Workflows;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DependencyInjection\ServiceLocator;
use Symfony\Component\Workflow\Definition;
use Symfony\Component\Workflow\Metadata\InMemoryMetadataStore;
use Symfony\Component\Workflow\StateMachine;
use Symfony\Component\Workflow\Transition;

final class WorkflowsTest extends TestCase
{
    public function testTheAppsOwnWorkflow(): void
    {
        $transitions = [new Transition('check', 'idea', 'checked'), new Transition('accept', 'checked', 'ready'), new Transition('release', 'ready', 'online'), new Transition('archive', 'online', 'old')];
        /** @var \SplObjectStorage<Transition, array> $metadata */
        $metadata = new \SplObjectStorage();
        $metadata[$transitions[1]] = ['right' => 'publish'];
        $machine = new StateMachine(new Definition(['idea', 'checked', 'ready', 'online', 'old'], $transitions, 'idea', new InMemoryMetadataStore(transitionsMetadata: $metadata)), name: 'editorial');
        $workflows = new Workflows(new ServiceLocator(['editorial' => static fn (): StateMachine => $machine]));
        $rules = (new PublishingRules('state'))->workflow('editorial', 'online');

        $this->assertSame('idea', $workflows->initial($rules));
        $rights = array_map(static fn (Transition $t): bool => $workflows->needsPublishRight($rules, $t), $transitions);
        $this->assertSame([false, true, true, true], $rights, 'its metadata says so, or it enters or leaves a public place');

        $this->expectExceptionMessage('no place "nowhere"');
        $workflows->definition((new PublishingRules('state'))->workflow('editorial', 'nowhere'));
    }

    public function testAnUnknownWorkflow(): void
    {
        $this->expectExceptionMessage('type: state_machine');
        (new Workflows(new ServiceLocator([])))->definition((new PublishingRules('state'))->workflow('missing', 'published'));
    }
}
