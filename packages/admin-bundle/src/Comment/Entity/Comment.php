<?php

declare(strict_types=1);

namespace AjroudSoftwares\AdminBundle\Comment\Entity;

use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * A remark of the team on a record, never shown on the site: on the whole of it, one field, or a passage of a field.
 * An answer has the id of the first remark in $thread.
 *
 * @internal
 */
#[ORM\Entity]
#[ORM\Table(name: 'admin_comment')]
#[ORM\Index(name: 'admin_comment_record', columns: ['admin', 'record'])]
class Comment
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    protected ?int $id = null; // set by Doctrine

    #[ORM\Column(length: 180, nullable: true)]
    public private(set) ?string $resolvedBy = null;

    #[ORM\Column(nullable: true)]
    public private(set) ?\DateTimeImmutable $resolvedAt = null;

    public function __construct(
        #[ORM\Column(length: 64)]
        public readonly string $admin,
        #[ORM\Column(length: 64)]
        public readonly string $record,
        #[ORM\Column(type: Types::TEXT)]
        public readonly string $text,
        #[ORM\Column(length: 180)]
        public readonly string $username,
        /** The AI app that wrote it for this user. */
        #[ORM\Column(length: 100, nullable: true)]
        public readonly ?string $app = null,
        #[ORM\Column(nullable: true)]
        public readonly ?int $thread = null,
        /** Input of the form: "body", "body__ar". */
        #[ORM\Column(length: 128, nullable: true)]
        public readonly ?string $field = null,
        #[ORM\Column(type: Types::TEXT, nullable: true)]
        public readonly ?string $passage = null,
        #[ORM\Column]
        public readonly \DateTimeImmutable $createdAt = new \DateTimeImmutable(),
    ) {
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    /** @param string|null $by null opens it again */
    public function resolve(?string $by): void
    {
        $this->resolvedBy = $by;
        $this->resolvedAt = $by !== null ? new \DateTimeImmutable() : null;
    }
}
