<?php

declare(strict_types=1);

namespace AjroudSoftwares\AdminBundle\Search;

use AjroudSoftwares\AdminBundle\Datagrid\ListQuery;
use Doctrine\Bundle\DoctrineBundle\Attribute\AsDoctrineListener;
use Doctrine\ORM\Event\OnFlushEventArgs;
use Doctrine\Persistence\Event\LifecycleEventArgs;
use Doctrine\Persistence\ObjectManager;
use Psr\Log\LoggerInterface;
use Symfony\Component\Console\ConsoleEvents;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpKernel\KernelEvents;

/**
 * Notes every change of a searched record, whoever makes it (admin, site, command), and sends the texts once the
 * response is gone. What fails stays in the queue for admin:search:sync.
 *
 * @internal
 */
#[AsDoctrineListener('onFlush')]
#[AsDoctrineListener('postPersist')]
#[AsDoctrineListener('postUpdate')]
#[AsDoctrineListener('postRemove')]
final class SearchListener
{
    /** @var \WeakMap<object, string> ids, which Doctrine clears from the records it deletes */
    private \WeakMap $deleted;

    public function __construct(private readonly SearchQueue $queue, private readonly SearchIndexer $indexer, private readonly ListQuery $lists, private readonly LoggerInterface $logger)
    {
        $this->deleted = new \WeakMap();
    }

    public function onFlush(OnFlushEventArgs $event): void
    {
        foreach ($event->getObjectManager()->getUnitOfWork()->getScheduledEntityDeletions() as $record) {
            $this->deleted[$record] = $this->lists->identifierOf($record);
        }
    }

    /** @param LifecycleEventArgs<ObjectManager> $event */
    public function postPersist(LifecycleEventArgs $event): void
    {
        $this->changed($event->getObject());
    }

    /** @param LifecycleEventArgs<ObjectManager> $event */
    public function postUpdate(LifecycleEventArgs $event): void
    {
        $this->changed($event->getObject());
    }

    /** @param LifecycleEventArgs<ObjectManager> $event */
    public function postRemove(LifecycleEventArgs $event): void
    {
        $this->changed($event->getObject());
    }

    #[AsEventListener(KernelEvents::TERMINATE)]
    #[AsEventListener(ConsoleEvents::TERMINATE)]
    public function send(): void
    {
        if (!$this->queue->takeTouched()) {
            return;
        }
        try {
            $this->indexer->sync();
        } catch (\Throwable $e) {
            $this->logger->error('Search: the changes wait for admin:search:sync. {message}', ['message' => $e->getMessage(), 'exception' => $e]);
        }
    }

    private function changed(object $record): void
    {
        // A translation of Gedmo, not a class the bundle requires.
        if (method_exists($record, 'getObjectClass') && method_exists($record, 'getForeignKey')) {
            [$class, $id] = [$record->getObjectClass(), $record->getForeignKey()];
            if (\is_string($class) && class_exists($class) && \is_scalar($id)) {
                $this->queue->add($class, (string) $id);
            }

            return;
        }
        $this->queue->add($record::class, $this->deleted[$record] ?? $this->lists->identifierOf($record));
    }
}
