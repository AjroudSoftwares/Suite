<?php

declare(strict_types=1);

namespace AjroudSoftwares\AdminBundle\Editing;

use AjroudSoftwares\AdminBundle\Editing\Entity\OpenForm;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\EntityManagerInterface;

/**
 * The admin_open_form table: who has which record open, and what they have not saved yet.
 *
 * @internal
 */
final readonly class OpenForms
{
    /** A form is open while its page says so; the page does it every 30 seconds. */
    private const string OPEN_FOR = '-90 seconds';
    private const string KEPT_FOR = '-30 days';

    private const array TYPES = ['seen_at' => Types::DATETIME_IMMUTABLE, 'saved_at' => Types::DATETIME_IMMUTABLE, 'form_values' => Types::JSON];

    public function __construct(private EntityManagerInterface $manager)
    {
    }

    public function find(string $admin, string $record, string $username): ?OpenForm
    {
        $form = $this->manager->getRepository(OpenForm::class)->findOneBy(['admin' => $admin, 'record' => $record, 'username' => $username]);
        if ($form !== null) {
            $this->manager->detach($form); // the table is written without the unit of work, which would keep this one
        }

        return $form;
    }

    /** @return list<string> the other people who have this record open now */
    public function others(string $admin, string $record, string $username): array
    {
        if ($record === '') {
            return []; // each one creates their own
        }

        return array_values(array_filter($this->manager->createQueryBuilder()->select('f.username')->from(OpenForm::class, 'f')
            ->where('f.admin = :admin AND f.record = :record AND f.username <> :me AND f.seenAt > :since')
            ->setParameter('admin', $admin)->setParameter('record', $record)->setParameter('me', $username)
            ->setParameter('since', new \DateTimeImmutable(self::OPEN_FOR), Types::DATETIME_IMMUTABLE)
            ->orderBy('f.username')->getQuery()->getSingleColumnResult(), \is_string(...)));
    }

    public function seen(string $admin, string $record, string $username): void
    {
        $this->write($admin, $record, $username, ['seen_at' => new \DateTimeImmutable()]);
    }

    /** @param array<string, mixed> $values by input */
    public function keep(string $admin, string $record, string $username, array $values, ?string $version): void
    {
        $now = new \DateTimeImmutable();
        $this->write($admin, $record, $username, ['seen_at' => $now, 'saved_at' => $now, 'form_values' => $values, 'form_version' => $version]);
        $this->manager->getConnection()->executeStatement('DELETE FROM admin_open_form WHERE seen_at < ?', [new \DateTimeImmutable(self::KEPT_FOR)], [Types::DATETIME_IMMUTABLE]);
    }

    /** The page was left: the person is no longer there, what they typed stays. */
    public function left(string $admin, string $record, string $username): void
    {
        $key = ['admin' => $admin, 'record' => $record, 'username' => $username];
        $connection = $this->manager->getConnection();
        $connection->executeStatement('DELETE FROM admin_open_form WHERE admin = :admin AND record = :record AND username = :username AND saved_at IS NULL', $key);
        $connection->update('admin_open_form', ['seen_at' => new \DateTimeImmutable('-1 day')], $key, ['seen_at' => Types::DATETIME_IMMUTABLE]);
    }

    /** The form was saved, or what was typed is no longer wanted. */
    public function forget(string $admin, string $record, string $username): void
    {
        $this->manager->getConnection()->delete('admin_open_form', ['admin' => $admin, 'record' => $record, 'username' => $username]);
    }

    /** @param array<string, mixed> $values by column */
    private function write(string $admin, string $record, string $username, array $values): void
    {
        $key = ['admin' => $admin, 'record' => $record, 'username' => $username];
        $connection = $this->manager->getConnection();
        if ($connection->update('admin_open_form', $values, $key, self::TYPES) > 0) {
            return;
        }
        try {
            $connection->insert('admin_open_form', $key + $values, self::TYPES);
        } catch (UniqueConstraintViolationException) {
            // The same page wrote it in the meantime, or MySQL counted no row because nothing differed.
        }
    }
}
