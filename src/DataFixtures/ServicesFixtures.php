<?php

declare(strict_types=1);

namespace App\DataFixtures;

use App\Entity\Admin;
use App\Entity\Service;
use Doctrine\Bundle\FixturesBundle\Fixture;
use Doctrine\Persistence\ObjectManager;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

class ServicesFixtures extends Fixture
{
    private UserPasswordHasherInterface $hasher;
    public function __construct(UserPasswordHasherInterface $hasher)
    {
        $this->hasher = $hasher;
    }

    public function load(ObjectManager $manager): void
    {
        $user = new Admin();
        $user->setUsername('admin');
        $user->setEmail('admin@example.com');
        $user->setPassword($this->hasher->hashPassword($user, '123456789'));
        $user->setRoles(['ROLE_ADMIN']);
        $manager->persist($user);
        for ($i = 0; $i < 10; $i++) {
            $service = new Service();
            $service->setTitle('Service ' . $i);
            $service->setDescription('Description ' . $i);
            $service->setDisabled(false);
            $manager->persist($service);
        }

        $manager->flush();
    }
}
