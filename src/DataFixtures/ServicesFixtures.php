<?php

declare(strict_types=1);

namespace App\DataFixtures;

use App\Entity\Admin;
use App\Entity\Project;
use App\Entity\Service;
use DateTime;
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
            $project = new Project();
            $project->setTitle('Project ' . $i);
            $project->setDescription('Description ' . $i);
            $project->setLink('https://www.google.com');
            $project->setImage('https://via.placeholder.com/150');
            $project->setCreatedAt(new DateTime());
            $project->setDisabled(false);
            $manager->persist($service);
            $manager->persist($project);
        }

        $manager->flush();
    }
}
