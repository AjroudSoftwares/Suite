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

        // "ready" is an approval; "old" was online, and people work in the others.
        $back = array_map(static fn (string $place): ?string => $workflows->beforeApproval($rules, $place), ['idea', 'checked', 'ready', 'online', 'old']);
        $this->assertSame([null, null, 'checked', null, null], $back);
        $this->assertSame(['release'], $workflows->publishing($rules));
        $this->assertNull($workflows->submitted($rules, 'idea'), 'it has no transition "submit"');

        $this->expectExceptionMessage('no place "nowhere"');
        $workflows->definition((new PublishingRules('state'))->workflow('editorial', 'nowhere'));
    }

    public function testTwoApprovalsInARowEndTogether(): void
    {
        $transitions = [new Transition('submit', 'draft', 'review'), new Transition('legal', 'review', 'legal_ok'), new Transition('chief', 'legal_ok', 'chief_ok'), new Transition('back', 'chief_ok', 'legal_ok'), new Transition('release', 'chief_ok', 'online')];
        /** @var \SplObjectStorage<Transition, array> $metadata */
        $metadata = new \SplObjectStorage();
        foreach ([1, 2, 3] as $approval) {
            $metadata[$transitions[$approval]] = ['right' => 'publish'];
        }
        $machine = new StateMachine(new Definition(['draft', 'review', 'legal_ok', 'chief_ok', 'online'], $transitions, 'draft', new InMemoryMetadataStore(transitionsMetadata: $metadata)), name: 'two');
        $workflows = new Workflows(new ServiceLocator(['two' => static fn (): StateMachine => $machine]));
        $rules = (new PublishingRules('state'))->workflow('two', 'online');

        $this->assertSame(['review', 'review'], [$workflows->beforeApproval($rules, 'legal_ok'), $workflows->beforeApproval($rules, 'chief_ok')]);
        $this->assertSame('review', $workflows->submitted($rules, 'draft'));
    }

    public function testAnUnknownWorkflow(): void
    {
        $this->expectExceptionMessage('type: state_machine');
        (new Workflows(new ServiceLocator([])))->definition((new PublishingRules('state'))->workflow('missing', 'published'));
    }
}
