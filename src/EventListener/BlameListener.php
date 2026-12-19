<?php

declare(strict_types=1);

namespace App\EventListener;

use App\Entity\traits\UserTraitEntity;
use App\Entity\User;
use Doctrine\Bundle\DoctrineBundle\Attribute\AsDoctrineListener;
use Doctrine\ORM\Event\OnFlushEventArgs;
use Doctrine\ORM\Events;
use Symfony\Bundle\SecurityBundle\Security;

/**
 * Fills createdBy / modifiedBy on entities using UserTraitEntity.
 * Only asks for the user when such an entity is being written, so public pages never touch the session.
 */
#[AsDoctrineListener(event: Events::onFlush)]
final readonly class BlameListener
{
    public function __construct(private Security $security)
    {
    }

    public function onFlush(OnFlushEventArgs $args): void
    {
        $em = $args->getObjectManager();
        $uow = $em->getUnitOfWork();
        $created = array_filter($uow->getScheduledEntityInsertions(), $this->isBlameable(...));
        $updated = array_filter($uow->getScheduledEntityUpdates(), $this->isBlameable(...));
        if (!$created && !$updated) {
            return;
        }
        $user = $this->security->getUser();
        if (!$user instanceof User) {
            return;
        }
        // The data API clears the entity manager after each write, which detaches the logged-in user: point to it again.
        if (!$em->contains($user) && $user->getId() !== null) {
            $user = $em->getReference($user::class, $user->getId());
        }
        foreach ([...array_values($created), ...array_values($updated)] as $entity) {
            // UserTraitEntity's methods (isBlameable() checked the trait; PHP has no type for "uses a trait").
            \assert(method_exists($entity, 'getCreatedBy') && method_exists($entity, 'setCreatedBy') && method_exists($entity, 'setModifiedBy'));
            if ($entity->getCreatedBy() === null && in_array($entity, $created, true)) {
                $entity->setCreatedBy($user);
            }
            $entity->setModifiedBy($user);
            $uow->recomputeSingleEntityChangeSet($em->getClassMetadata($entity::class), $entity);
        }
    }

    private function isBlameable(object $entity): bool
    {
        for ($class = $entity::class; $class !== false; $class = get_parent_class($class)) {
            if (in_array(UserTraitEntity::class, class_uses($class), true)) {
                return true;
            }
        }

        return false;
    }
}
