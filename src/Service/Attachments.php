<?php

declare(strict_types=1);

namespace App\Service;

use App\Api\ContentResources;
use App\Entity\Attachment;
use Doctrine\DBAL\Exception\TableNotFoundException;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\Uid\AbstractUid;

/** Private files kept with any record the data API knows, in the folder attachments/ of the private storage. */
final readonly class Attachments
{
    public const int MAX_BYTES = 20 * 1024 * 1024;
    private const string FOLDER = 'attachments';

    public function __construct(
        private EntityManagerInterface $em,
        private ContentResources $resources,
        private UploadService $uploads,
        private Security $security,
    ) {
    }

    /** @return array{type: string, id: string}|null null when the record cannot have files */
    public function key(object $record): ?array
    {
        $type = $record instanceof Attachment ? null : $this->resources->nameOf($record::class);
        if ($type === null) {
            return null;
        }
        $id = $this->em->getClassMetadata($record::class)->getIdentifierValues($record);
        $id = reset($id);

        return match (true) {
            $id instanceof AbstractUid => ['type' => $type, 'id' => $id->toBase32()],
            \is_int($id), \is_string($id) => ['type' => $type, 'id' => (string) $id],
            default => null,
        };
    }

    /** Who opens the record's page sees its files, who may change the record adds and deletes them. */
    public function isAllowed(string $type, bool $change = false): bool
    {
        return $this->security->isGranted('ROLE_ADMIN')
            || $this->security->isGranted(strtoupper('admin_' . $type . ($change ? '_run' : '_detail')));
    }

    /** The record behind a type and an id, or null. */
    public function record(string $type, string $id): ?object
    {
        $class = $this->resources->all()[$type]['class'] ?? null;
        if ($class === null || $class === Attachment::class) {
            return null;
        }
        try {
            return $this->em->find($class, $id);
        } catch (\Doctrine\DBAL\Types\ConversionException) {
            return null; // not an id of this kind of record
        }
    }

    /** @return list<Attachment>|null oldest first; null when the migration has not run yet or it cannot have files */
    public function of(object $record): ?array
    {
        $key = $this->key($record);
        if ($key === null) {
            return null;
        }
        try {
            return $this->em->getRepository(Attachment::class)->findBy(['recordType' => $key['type'], 'recordId' => $key['id']], ['id' => 'ASC']);
        } catch (TableNotFoundException) {
            return null;
        }
    }

    public function add(object $record, UploadedFile $file): Attachment
    {
        $key = $this->key($record) ?? throw new \InvalidArgumentException('This record cannot have files.');
        $name = trim((string) preg_replace('/[\x00-\x1F\x7F\/\\\\]+/u', ' ', $file->getClientOriginalName())) ?: 'file';
        $mimeType = $file->getMimeType() ?? 'application/octet-stream';
        $path = $this->uploads->storePrivate($file, self::FOLDER);
        $attachment = new Attachment($key['type'], $key['id'], mb_substr($name, -255), $path, mb_substr($mimeType, 0, 100), (int) $file->getSize());
        $this->em->persist($attachment);
        $this->em->flush();

        return $attachment;
    }

    /** @return resource|null null when the file is gone from the storage */
    public function read(Attachment $attachment)
    {
        return $this->uploads->readPrivate($attachment->getPath());
    }

    /** The file itself goes once the database has let go of it (AttachmentCleanupListener). */
    public function delete(Attachment $attachment): void
    {
        $this->em->remove($attachment);
        $this->em->flush();
    }
}
