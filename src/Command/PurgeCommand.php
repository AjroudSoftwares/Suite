<?php

declare(strict_types=1);

namespace App\Command;

use App\Entity\Contact;
use App\Entity\Meeting;
use App\Entity\Notification;
use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\Argument;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Attribute\Option;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;

/** Personal data is not kept forever. Nothing is deleted without --force; run it from a scheduled job once the delay is agreed. */
#[AsCommand(name: 'app:purge', description: 'Delete old visitor requests and notifications (preview unless --force)')]
final readonly class PurgeCommand
{
    public function __construct(private EntityManagerInterface $entityManager)
    {
    }

    public function __invoke(
        SymfonyStyle $io,
        #[Argument('Age in months')]
        int $months = 36,
        #[Option('Really delete')]
        bool $force = false,
    ): int {
        if ($months < 1) {
            $io->error('The age must be at least one month.');

            return Command::INVALID;
        }
        $before = new DateTimeImmutable("-$months months");

        // A meeting linked to a prospect belongs to that business relation: it stays with it.
        $requests = $this->entityManager
            ->createQuery('SELECT c FROM ' . Contact::class . ' c WHERE c.createdAt < :before')
            ->setParameter('before', $before)
            ->getResult();
        $requests = array_filter($requests, static fn(Contact $c) => !$c instanceof Meeting || $c->getProspect() === null);
        $notifications = $this->entityManager
            ->createQuery('SELECT n FROM ' . Notification::class . ' n WHERE n.createdAt < :before')
            ->setParameter('before', $before)
            ->getResult();

        $io->writeln(sprintf('%d request(s) and %d notification(s) older than %s.', count($requests), count($notifications), $before->format('Y-m-d')));
        if (!$force) {
            $io->note('Preview only. Add --force to delete them.');

            return Command::SUCCESS;
        }
        foreach ([...$requests, ...$notifications] as $entity) {
            $this->entityManager->remove($entity);
        }
        $this->entityManager->flush();
        $io->success('Deleted.');

        return Command::SUCCESS;
    }
}
