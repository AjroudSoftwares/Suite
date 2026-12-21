<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\Note;
use App\Entity\User;
use Doctrine\DBAL\Exception\TableNotFoundException;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\SecurityBundle\Security;

/** Dated notes on any record the data API knows, kept by record name and id like attachments (Attachments::key()). */
final readonly class Notes
{
    public function __construct(private EntityManagerInterface $em, private Attachments $records, private Security $security)
    {
    }

    /** @return list<Note>|null newest first; null when the migration has not run yet or the record cannot have notes */
    public function of(object $record): ?array
    {
        $key = $record instanceof Note ? null : $this->records->key($record);
        if ($key === null) {
            return null;
        }
        try {
            return $this->em->getRepository(Note::class)->findBy(['recordType' => $key['type'], 'recordId' => $key['id']], ['createdAt' => 'DESC', 'id' => 'DESC']);
        } catch (TableNotFoundException) {
            return null;
        }
    }

    /** @return array{type: string, id: string}|null */
    public function key(object $record): ?array
    {
        return $record instanceof Note ? null : $this->records->key($record);
    }

    /** Who opens the record's page reads its notes, who may change the record writes them. */
    public function isAllowed(string $type, bool $change = false): bool
    {
        return $this->records->isAllowed($type, $change);
    }

    public function record(string $type, string $id): ?object
    {
        $record = $this->records->record($type, $id);

        return $record instanceof Note ? null : $record;
    }

    /** Its author or an administrator, among those who may change the record. */
    public function canDelete(Note $note): bool
    {
        if (!$this->isAllowed($note->getRecordType(), change: true)) {
            return false;
        }
        $user = $this->security->getUser();

        return $this->security->isGranted('ROLE_ADMIN') || ($user instanceof User && $note->getCreatedBy()?->getId() === $user->getId());
    }

    public function add(object $record, string $text): Note
    {
        $key = $this->key($record) ?? throw new \InvalidArgumentException('This record cannot have notes.');
        $note = (new Note())->setRecordType($key['type'])->setRecordId($key['id'])->setText($text);
        $this->em->persist($note);
        $this->em->flush();

        return $note;
    }

    public function delete(Note $note): void
    {
        $this->em->remove($note);
        $this->em->flush();
    }
}
