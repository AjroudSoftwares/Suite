<?php

declare(strict_types=1);

namespace App\EventListener;

use App\Entity\Note;
use App\Service\Notes;
use Doctrine\Bundle\DoctrineBundle\Attribute\AsDoctrineListener;
use Doctrine\ORM\Event\OnFlushEventArgs;
use Doctrine\ORM\Events;
use Psr\Container\ContainerInterface;
use Symfony\Component\DependencyInjection\Attribute\AutowireLocator;

/** A deleted record takes its notes along, in the same transaction. */
#[AsDoctrineListener(event: Events::onFlush)]
final readonly class NoteCleanupListener
{
    /** @param ContainerInterface $services lazy: Notes needs the entity manager this listener belongs to */
    public function __construct(
        #[AutowireLocator([Notes::class])]
        private ContainerInterface $services,
    ) {
    }

    public function onFlush(OnFlushEventArgs $args): void
    {
        $em = $args->getObjectManager();
        $deletions = array_filter($em->getUnitOfWork()->getScheduledEntityDeletions(), static fn (object $entity): bool => !$entity instanceof Note);
        if ($deletions === []) {
            return;
        }
        $notes = $this->services->get(Notes::class);
        foreach ($deletions as $entity) {
            foreach ($notes->of($entity) ?? [] as $note) {
                $em->remove($note);
            }
        }
    }
}
