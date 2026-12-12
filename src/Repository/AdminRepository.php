<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\Admin;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Security\Core\Exception\UnsupportedUserException;
use Symfony\Component\Security\Core\User\PasswordAuthenticatedUserInterface;
use Symfony\Component\Security\Core\User\PasswordUpgraderInterface;
use Symfony\Component\Security\Core\User\UserInterface;

/**
 * @extends ServiceEntityRepository<Admin>
 */
class AdminRepository extends ServiceEntityRepository implements PasswordUpgraderInterface
{
    public function __construct(
        ManagerRegistry $registry,
        #[Autowire(param: 'app.default_feed_user')]
        private readonly string $defaultFeedUser,
    ) {
        parent::__construct($registry, Admin::class);
    }

    /**
     * Whose feeds to show: the logged-in user's, or the default user's (app.default_feed_user) if nobody is logged in
     * or they have none; the first admin on an install where that user doesn't exist.
     */
    public function findFeedOwner(?UserInterface $user): ?Admin
    {
        if ($user instanceof Admin && !$user->getFeedProviders()->isEmpty()) {
            return $user;
        }

        return $this->findOneBy(['username' => $this->defaultFeedUser]) ?? $this->findOneBy([], ['id' => 'ASC']);
    }

    /**
     * Used to upgrade (rehash) the user's password automatically over time.
     */
    public function upgradePassword(PasswordAuthenticatedUserInterface $user, string $newHashedPassword): void
    {
        if (!$user instanceof Admin) {
            throw new UnsupportedUserException(sprintf('Instances of "%s" are not supported.', $user::class));
        }

        $user->setPassword($newHashedPassword);
        $this->getEntityManager()->persist($user);
        $this->getEntityManager()->flush();
    }
}
