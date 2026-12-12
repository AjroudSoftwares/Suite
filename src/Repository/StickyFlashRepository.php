<?php

namespace App\Repository;

use App\Entity\StickyFlash;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<StickyFlash>
 */
class StickyFlashRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, StickyFlash::class);
    }

    /** @return StickyFlash[] shown on the public site */
    public function findPublished(): array
    {
        return $this->findBy(['disabled' => false], ['id' => 'ASC']);
    }
}
