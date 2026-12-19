<?php

declare(strict_types=1);

namespace App\Exchange;

use AjroudSoftwares\AdminBundle\Import\ImportHistory;
use AjroudSoftwares\AdminBundle\Import\ImportRun;
use AjroudSoftwares\AdminBundle\Import\ProfileStore;
use AjroudSoftwares\AdminBundle\Import\SessionExchangeStore;
use App\Entity\ExchangeProfile;
use App\Entity\ExchangeRun;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Import and export profiles and the import history of the back office, in the database (tables exchange_profile and exchange_run), so they
 * are shared by every admin and kept after logout. Until the migration has run, the bundle's session store stands in.
 */
final class DoctrineExchangeStore implements ProfileStore, ImportHistory
{
    private ?bool $ready = null;

    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly SessionExchangeStore $session,
    ) {
    }

    public function names(string $admin, string $kind): array
    {
        if (!$this->ready()) {
            return $this->session->names($admin, $kind);
        }

        return array_map(
            static fn (ExchangeProfile $profile): string => $profile->getName(),
            $this->em->getRepository(ExchangeProfile::class)->findBy(['resource' => $admin, 'kind' => $kind], ['name' => 'ASC']),
        );
    }

    public function load(string $admin, string $kind, string $name): ?array
    {
        if (!$this->ready()) {
            return $this->session->load($admin, $kind, $name);
        }

        return $this->profile($admin, $kind, $name)?->getSettings();
    }

    public function save(string $admin, string $kind, string $name, array $settings): void
    {
        if (!$this->ready()) {
            $this->session->save($admin, $kind, $name, $settings);

            return;
        }
        $profile = $this->profile($admin, $kind, $name);
        if ($profile === null) {
            $this->em->persist(new ExchangeProfile($admin, mb_substr($name, 0, 120), $settings, $kind));
        } else {
            $profile->setSettings($settings);
        }
        $this->em->flush();
    }

    public function delete(string $admin, string $kind, string $name): void
    {
        if (!$this->ready()) {
            $this->session->delete($admin, $kind, $name);

            return;
        }
        $profile = $this->profile($admin, $kind, $name);
        if ($profile !== null) {
            $this->em->remove($profile);
            $this->em->flush();
        }
    }

    public function record(ImportRun $run): void
    {
        if (!$this->ready()) {
            $this->session->record($run);

            return;
        }
        $stored = $this->em->find(ExchangeRun::class, $run->id);
        if ($stored === null) {
            $this->em->persist(ExchangeRun::fromRun($run));
        } else {
            $stored->markUndone($run->undoneAt);
        }
        $this->em->flush();
    }

    public function latest(string $admin, int $limit = 10): array
    {
        if (!$this->ready()) {
            return $this->session->latest($admin, $limit);
        }
        $runs = $this->em->getRepository(ExchangeRun::class)->findBy(['resource' => $admin, 'kind' => 'import'], ['createdAt' => 'DESC'], $limit);

        return array_map(static fn (ExchangeRun $run): ImportRun => $run->toRun(), $runs);
    }

    public function get(string $id): ?ImportRun
    {
        if (!$this->ready()) {
            return $this->session->get($id);
        }

        return $this->em->find(ExchangeRun::class, $id)?->toRun();
    }

    private function profile(string $admin, string $kind, string $name): ?ExchangeProfile
    {
        return $this->em->getRepository(ExchangeProfile::class)->findOneBy(['resource' => $admin, 'kind' => $kind, 'name' => $name]);
    }

    /** Whether the migration has run (code must work before it). */
    private function ready(): bool
    {
        return $this->ready ??= $this->em->getConnection()->createSchemaManager()->tablesExist(['exchange_profile', 'exchange_run']);
    }
}
