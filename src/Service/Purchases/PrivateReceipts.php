<?php

declare(strict_types=1);

namespace App\Service\Purchases;

use App\Backoffice\MediaStorage;
use App\Entity\Expense;
use App\Event\TickEvent;
use App\Service\UploadService;
use App\Storage\Storages;
use Doctrine\ORM\EntityManagerInterface;
use League\Flysystem\FilesystemException;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;

/**
 * Receipts added before 0.21.0 are among the public images, where anyone who guesses the address can open them: the
 * hourly tick moves them to the private files, once. A file that cannot be moved stays where it is until the next one.
 */
#[AsEventListener]
final readonly class PrivateReceipts
{
    private const string PUBLIC = 'assets/media/expenses/';

    public function __construct(private EntityManagerInterface $em, private Storages $storages)
    {
    }

    public function __invoke(TickEvent $event): void
    {
        /** @var list<array{id: int, receipt: string}> $expenses */
        $expenses = $this->em->createQuery('SELECT e.id, e.receipt FROM ' . Expense::class . ' e WHERE e.receipt LIKE :public')
            ->setParameter('public', self::PUBLIC . '%')->getArrayResult();
        $moved = 0;
        foreach ($expenses as ['id' => $id, 'receipt' => $old]) {
            $new = UploadService::privateKey(MediaStorage::RECEIPTS, pathinfo($old, PATHINFO_EXTENSION));
            try {
                $this->storages->files()->writeStream($new, $this->storages->media()->readStream($old));
                $this->em->createQuery('UPDATE ' . Expense::class . ' e SET e.receipt = :new WHERE e.id = :id')->execute(['new' => $new, 'id' => $id]);
                $this->storages->media()->delete($old);
                ++$moved;
            } catch (FilesystemException) {
                continue;
            }
        }
        if ($moved > 0) {
            $event->report(\sprintf('%d receipt(s) moved to the private files.', $moved));
        }
    }
}
