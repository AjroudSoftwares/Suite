<?php

declare(strict_types=1);

namespace AjroudSoftwares\AdminBundle\Publishing;

use AjroudSoftwares\AdminBundle\Form\TranslationFields;
use AjroudSoftwares\AdminBundle\Publishing\Entity\PlannedTransition;
use AjroudSoftwares\AdminBundle\Datagrid\ListQuery;
use AjroudSoftwares\AdminBundle\Resource\AdminResource;
use AjroudSoftwares\AdminBundle\Resource\ResourceRegistry;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Publishes and unpublishes at a planned time. Something must call run() regularly: the command admin:publishing:run,
 * or a scheduler of yours. See docs/how-to/schedule-publishing.md.
 */
final readonly class Schedules
{
    public function __construct(
        private EntityManagerInterface $manager,
        private ResourceRegistry $registry,
        private ListQuery $lists,
        private Transitions $transitions,
        private RecordStates $states,
        private Workflows $workflows,
        private TranslationFields $translations,
        private TranslatorInterface $translator,
        private ?LoggerInterface $logger = null,
    ) {
    }

    /**
     * Makes the transitions whose time has come. Can run twice at the same time: each one is taken once.
     *
     * @return int how many were made
     */
    public function run(): int
    {
        $this->translations->prepare();
        $rows = $this->manager->createQueryBuilder()->select('p')->from(PlannedTransition::class, 'p')
            ->where('p.state = :waiting AND p.dueAt <= :now')->setParameter('waiting', PlannedTransition::WAITING)
            ->setParameter('now', new \DateTimeImmutable(), Types::DATETIME_IMMUTABLE)->orderBy('p.dueAt')->addOrderBy('p.id')->setMaxResults(200)
            ->getQuery()->getResult();
        /** @var list<PlannedTransition> $rows */
        $done = 0;
        foreach ($rows as $planned) {
            $id = (int) $planned->getId();
            if ($this->manager->getConnection()->update('admin_schedule', ['state' => PlannedTransition::RUNNING], ['id' => $id, 'state' => PlannedTransition::WAITING]) !== 1) {
                continue; // cancelled, or taken by another run
            }
            try {
                $done += $this->make($planned) ? 1 : 0;
                $this->remove($id);
            } catch (TransitionRefused $e) {
                $this->fail($id, $e->getMessage());
            } catch (\Throwable $e) {
                $this->logger?->error('A planned transition failed.', ['exception' => $e, 'admin' => $planned->admin, 'record' => $planned->record]);
                $this->fail($id, $this->translator->trans('publishing.schedule.crashed', [], 'AjroudAdmin'));
                if (!$this->manager->isOpen()) {
                    break; // the next run does the others
                }
            }
        }

        return $done;
    }

    /** @internal */
    public function plan(AdminResource $resource, string $record, string $locale, string $transition, \DateTimeImmutable $due, string $username): void
    {
        $this->manager->getConnection()->insert('admin_schedule', [
            'admin' => $resource->name(), 'record' => $record, 'locale' => $locale, 'transition' => $transition,
            'due_at' => $due, 'username' => $username, 'state' => PlannedTransition::WAITING,
        ], ['due_at' => Types::DATETIME_IMMUTABLE]);
    }

    /** @internal */
    public function cancel(int $id, string $admin, string $record): bool
    {
        return (int) $this->manager->getConnection()->delete('admin_schedule', ['id' => $id, 'admin' => $admin, 'record' => $record]) > 0;
    }

    /**
     * @internal
     *
     * @return list<PlannedTransition> the next one first
     */
    public function of(string $admin, string $record): array
    {
        return $this->manager->getRepository(PlannedTransition::class)->findBy(['admin' => $admin, 'record' => $record, 'state' => [PlannedTransition::WAITING, PlannedTransition::RUNNING, PlannedTransition::FAILED, PlannedTransition::CANCELLED]], ['dueAt' => 'ASC', 'id' => 'ASC'], 50);
    }

    /** False when somebody already did it by hand. */
    private function make(PlannedTransition $planned): bool
    {
        $resource = $this->registry->has($planned->admin) ? $this->registry->get($planned->admin) : null;
        $rules = $resource?->config->getPublishing();
        // Not through the admin's own query, which may depend on the person who looks.
        $record = $resource !== null ? $this->lists->manager($resource)->find($resource->metadata->entity, $planned->record) : null;
        if ($resource === null || $rules === null || $record === null) {
            return false;
        }
        $place = $this->states->place($resource, $record, $planned->locale);
        foreach ($this->workflows->definition($rules)->getTransitions() as $transition) {
            if ($transition->getName() === $planned->transition && \in_array($place, $transition->getTos(), true)) {
                return false;
            }
        }
        $this->transitions->apply($resource, $record, $planned->transition, $planned->locale, $planned->username);

        return true;
    }

    private function fail(int $id, string $error): void
    {
        $this->manager->getConnection()->update('admin_schedule', ['state' => PlannedTransition::FAILED, 'error' => $error], ['id' => $id]);
    }

    private function remove(int $id): void
    {
        $this->manager->getConnection()->delete('admin_schedule', ['id' => $id]);
    }
}
