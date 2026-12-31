<?php

declare(strict_types=1);

namespace App\Service\Crm;

use App\Entity\AbstractProspect;
use App\Entity\Attachment;
use App\Entity\Client;
use App\Entity\Note;
use App\Entity\Prospect;
use App\Event\ClientsMergedEvent;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Mapping\ManyToManyOwningSideMapping;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;
use Symfony\Component\String\Slugger\AsciiSlugger;

/**
 * Clients and prospects entered twice: the ones sharing an email, a phone, a tax ID or a name, and their merge into one
 * record that receives everything attached to the other (documents, deals, tasks, people, notes, files, custom fields).
 */
final readonly class Duplicates
{
    /** Legal forms and small words that do not tell two companies apart. */
    private const array NOISE = ['sarl', 'suarl', 'sas', 'sasu', 'sa', 'spa', 'srl', 'gmbh', 'ltd', 'llc', 'inc', 'ste', 'societe', 'company', 'co', 'the', 'la', 'le', 'les', 'l'];

    public function __construct(
        private EntityManagerInterface $em,
        private LeadConverter $converter,
        private EventDispatcherInterface $events,
    ) {
    }

    /**
     * Records that look the same, clients first then the oldest: the first of each group is the one to keep.
     *
     * @return list<array{records: non-empty-list<AbstractProspect>, reasons: list<string>}> reasons: email, phone, tax_id, name
     */
    public function groups(): array
    {
        $records = [];
        $parent = [];
        $seen = [];
        $reasons = [];
        foreach ($this->em->getRepository(AbstractProspect::class)->findBy([], ['id' => 'ASC']) as $record) {
            $id = (int) $record->getId();
            $records[$id] = $record;
            $parent[$id] = $id;
            foreach (self::keys($record) as $reason => $key) {
                if (isset($seen[$reason][$key])) {
                    $parent[self::root($parent, $id)] = self::root($parent, $seen[$reason][$key]);
                    $reasons[$id][$reason] = true;
                } else {
                    $seen[$reason][$key] = $id;
                }
            }
        }
        $groups = [];
        foreach ($records as $id => $record) {
            $groups[self::root($parent, $id)]['records'][] = $record;
            $groups[self::root($parent, $id)]['reasons'] = ($groups[self::root($parent, $id)]['reasons'] ?? []) + ($reasons[$id] ?? []);
        }
        $duplicates = [];
        foreach ($groups as $group) {
            if (\count($group['records']) > 1) {
                usort($group['records'], static fn (AbstractProspect $a, AbstractProspect $b): int => [$b instanceof Client, $a->getId()] <=> [$a instanceof Client, $b->getId()]);
                $duplicates[] = ['records' => $group['records'], 'reasons' => array_keys($group['reasons'])];
            }
        }

        return $duplicates;
    }

    /**
     * Moves everything of $removed to $kept, then deletes $removed, all or nothing. A prospect that receives a client
     * becomes a client. Returns the kept record, read again.
     */
    public function merge(AbstractProspect $kept, AbstractProspect $removed): AbstractProspect
    {
        [$keptId, $removedId] = [(int) $kept->getId(), (int) $removed->getId()];
        if ($keptId === $removedId) {
            throw new \LogicException('A record cannot be merged with itself.');
        }

        return $this->em->wrapInTransaction(function () use ($kept, $removed, $keptId, $removedId): AbstractProspect {
            // What the kept record does not say, the other one may.
            $kept->setEmail($kept->getEmail() ?: $removed->getEmail())->setPhone($kept->getPhone() ?? $removed->getPhone())
                ->setWebsite($kept->getWebsite() ?? $removed->getWebsite())->setAddress($kept->getAddress() ?: $removed->getAddress())
                ->setTaxId($kept->getTaxId() ?: $removed->getTaxId())->setLanguage($kept->getLanguage() ?? $removed->getLanguage())
                ->setSource($kept->getSource() ?? $removed->getSource())->setOwner($kept->getOwner() ?? $removed->getOwner());
            $description = trim((string) $removed->getDescription());
            if ($description !== '' && !str_contains((string) $kept->getDescription(), $description)) {
                $kept->setDescription(trim($kept->getDescription() . "\n\n" . $description));
            }
            $own = array_filter($kept->getCustomFields(), static fn (mixed $value): bool => $value !== '');
            $kept->setCustomFields($own + $removed->getCustomFields());
            $this->em->flush();
            [$keptType, $removedType] = [$kept instanceof Client ? 'client' : 'prospect', $removed instanceof Client ? 'client' : 'prospect'];
            if ($removed instanceof Client && $kept instanceof Prospect) {
                $this->converter->toClient($kept);
            }
            $this->em->clear();
            $this->moveRelations($keptId, $removedId);
            $type = $removedType === 'client' ? 'client' : $keptType;
            foreach ([Note::class, Attachment::class] as $class) {
                foreach ([[$keptType, $keptId], [$removedType, $removedId]] as [$from, $id]) {
                    $this->em->createQuery('UPDATE ' . $class . ' r SET r.recordType = :type, r.recordId = :kept WHERE r.recordType = :from AND r.recordId = :id')
                        ->execute(['type' => $type, 'kept' => (string) $keptId, 'from' => $from, 'id' => (string) $id]);
                }
            }
            $this->events->dispatch(new ClientsMergedEvent($keptId, $removedId));
            $gone = $this->em->find(AbstractProspect::class, $removedId);
            if ($gone !== null) {
                $this->em->remove($gone); // its relations are read again: nothing left to take along
                $this->em->flush();
            }

            return $this->em->find(AbstractProspect::class, $keptId) ?? throw new \LogicException('The kept record is gone.');
        });
    }

    /** Every relation of every entity, those of modules included, that points to the removed record. */
    private function moveRelations(int $kept, int $removed): void
    {
        $connection = $this->em->getConnection();
        foreach ($this->em->getMetadataFactory()->getAllMetadata() as $metadata) {
            foreach ($metadata->getAssociationMappings() as $field => $mapping) {
                if (isset($mapping->inherited) || !is_a($mapping->targetEntity, AbstractProspect::class, true)) {
                    continue;
                }
                if ($mapping->isToOneOwningSide() && !$metadata->isMappedSuperclass) {
                    $this->em->createQuery(\sprintf('UPDATE %s e SET e.%s = :kept WHERE e.%s = :removed', $metadata->getName(), $field, $field))
                        ->execute(['kept' => $kept, 'removed' => $removed]);
                }
            }
            foreach (is_a($metadata->getName(), AbstractProspect::class, true) ? $metadata->getAssociationMappings() : [] as $mapping) {
                if ($mapping instanceof ManyToManyOwningSideMapping && !isset($mapping->inherited)) {
                    [$table, $own, $other] = [$mapping->joinTable->name, $mapping->joinTable->joinColumns[0]->name, $mapping->joinTable->inverseJoinColumns[0]->name];
                    $connection->executeStatement(\sprintf('UPDATE %1$s SET %2$s = :kept WHERE %2$s = :removed AND %3$s NOT IN (SELECT %3$s FROM (SELECT %3$s FROM %1$s WHERE %2$s = :kept) AS had)', $table, $own, $other), ['kept' => $kept, 'removed' => $removed]);
                }
            }
        }
    }

    /** @param array<int, int> $parent each record's link towards the first of its group */
    private static function root(array $parent, int $id): int
    {
        while (($parent[$id] ?? $id) !== $id) {
            $id = $parent[$id];
        }

        return $id;
    }

    /** @return array<string, string> what tells it is the same one, by reason; nothing too short to mean anything */
    private static function keys(AbstractProspect $record): array
    {
        $digits = (string) preg_replace('/\D+/', '', (string) $record->getPhone());
        $words = array_diff(explode(' ', new AsciiSlugger()->slug((string) $record->getUsername(), ' ')->lower()->toString()), self::NOISE);
        $keys = [
            'email' => mb_strtolower(trim((string) $record->getEmail())),
            // the last 8 digits: with or without the country code
            'phone' => \strlen($digits) >= 8 ? substr($digits, -8) : '',
            'tax_id' => (string) preg_replace('/[^A-Z0-9]+/', '', strtoupper((string) $record->getTaxId())),
            'name' => implode(' ', $words),
        ];

        return array_filter($keys, static fn (string $key): bool => mb_strlen($key) >= 3);
    }
}
