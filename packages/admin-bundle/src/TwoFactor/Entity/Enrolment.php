<?php

declare(strict_types=1);

namespace AjroudSoftwares\AdminBundle\TwoFactor\Entity;

use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * The second step of a user's login. The secret is encrypted, the recovery codes are hashed.
 *
 * @internal
 */
#[ORM\Entity]
#[ORM\Table(name: 'admin_two_factor')]
#[ORM\UniqueConstraint(name: 'admin_two_factor_user', columns: ['firewall', 'username'])]
class Enrolment
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    protected ?int $id = null; // set by Doctrine

    /** Wrong codes in a row. Changed with a query. */
    #[ORM\Column]
    public private(set) int $failures = 0;

    #[ORM\Column(nullable: true)]
    public private(set) ?\DateTimeImmutable $lockedUntil = null;

    /** @param string $recovery hashes, separated by a space */
    public function __construct(
        #[ORM\Column(length: 100)]
        public readonly string $firewall,
        #[ORM\Column(length: 180)]
        public readonly string $username,
        #[ORM\Column(length: 255)]
        public readonly string $secret,
        #[ORM\Column(type: Types::TEXT)]
        public private(set) string $recovery,
        /** Last time step used, so that a code works once. Changed with a query, as the recovery codes. */
        #[ORM\Column]
        public private(set) int $lastStep,
        #[ORM\Column]
        public private(set) \DateTimeImmutable $enabledAt = new \DateTimeImmutable(),
    ) {
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    /** Changes when the user sets it up again. */
    public function version(): string
    {
        return $this->id . ':' . substr(hash('sha256', $this->secret), 0, 16);
    }

    public function recoveryLeft(): int
    {
        return $this->recovery === '' ? 0 : \count(explode(' ', $this->recovery));
    }
}
