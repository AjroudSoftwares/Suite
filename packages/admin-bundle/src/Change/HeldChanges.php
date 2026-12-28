<?php

declare(strict_types=1);

namespace AjroudSoftwares\AdminBundle\Change;

use AjroudSoftwares\AdminBundle\Change\Entity\HeldChange;
use AjroudSoftwares\AdminBundle\Form\FormValues;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Form\FormInterface;

/**
 * Changes to something public made by an AI app, or by someone who may not publish. They wait outside the record: the
 * live version does not move until a person who may publish opens the change in the admin's form and saves it. Written
 * straight to the database, so that holding a change never saves the record it was tried on.
 *
 * @internal
 */
final readonly class HeldChanges
{
    /** Query parameter that opens the admin's form with a held change. */
    public const string PARAMETER = 'change';

    public function __construct(private EntityManagerInterface $manager)
    {
    }

    /** The change of this record the same author already proposed. */
    public function pending(string $admin, string $record, string $username, ?string $app): ?HeldChange
    {
        return $this->manager->getRepository(HeldChange::class)->findOneBy(['admin' => $admin, 'record' => $record, 'app' => $app, 'username' => $username]);
    }

    /**
     * @param array<string, mixed> $values by form input
     * @param int|null             $replaces id of the author's earlier change of this record
     */
    public function hold(string $admin, ?string $record, array $values, ?int $replaces, string $username, ?string $app): int
    {
        $connection = $this->manager->getConnection();
        $connection->beginTransaction();
        try {
            if ($replaces !== null) {
                $this->remove($replaces);
            }
            $connection->insert('admin_change', [
                'created_at' => new \DateTimeImmutable(),
                'admin' => $admin,
                'record' => $record,
                'app' => $app,
                'username' => $username,
                'form_values' => $values,
            ], ['created_at' => Types::DATETIME_IMMUTABLE, 'form_values' => Types::JSON]);
            $id = (int) $connection->lastInsertId();
            $connection->commit();
        } catch (\Throwable $e) {
            $connection->rollBack();
            throw $e;
        }

        return $id;
    }

    /** Whatever its record. */
    public function get(int $id, string $admin): ?HeldChange
    {
        return $this->manager->getRepository(HeldChange::class)->findOneBy(['id' => $id, 'admin' => $admin]);
    }

    /** The change a person opens, only on the form of the record it is about. */
    public function find(int $id, string $admin, ?string $record): ?HeldChange
    {
        return $this->manager->getRepository(HeldChange::class)->findOneBy(['id' => $id, 'admin' => $admin, 'record' => $record]);
    }

    /**
     * Shows the proposed values in the form's inputs; the record itself is not touched before the person submits.
     *
     * @param FormInterface<mixed> $form
     */
    public function fill(FormInterface $form, HeldChange $change): void
    {
        FormValues::fill($form, $change->values);
    }

    public function remove(int $id): bool
    {
        return $this->manager->getConnection()->executeStatement('DELETE FROM admin_change WHERE id = ?', [$id]) > 0;
    }

    /** @return list<HeldChange> newest first, of every admin or of one, of every record or of one */
    public function latest(int $limit, ?string $admin = null, ?string $record = null): array
    {
        return $this->manager->getRepository(HeldChange::class)->findBy(array_filter(['admin' => $admin, 'record' => $record], \is_string(...)), ['id' => 'DESC'], $limit);
    }
}
