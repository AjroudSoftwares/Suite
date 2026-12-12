<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\Notification;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Notification>
 */
class NotificationRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Notification::class);
    }

    /** @return Notification[] newest first */
    public function findLatest(?int $limit = null): array
    {
        return $this->findBy([], ['createdAt' => 'DESC'], $limit);
    }

    /** @return Notification[] newest first */
    public function findUnread(): array
    {
        return $this->findBy(['isRead' => false], ['createdAt' => 'DESC']);
    }

    public function markAllRead(): void
    {
        $this->createQueryBuilder('n')->update()->set('n.isRead', 'true')->where('n.isRead = false')->getQuery()->execute();
    }

    public function deleteAll(): void
    {
        $this->createQueryBuilder('n')->delete()->getQuery()->execute();
    }
}
