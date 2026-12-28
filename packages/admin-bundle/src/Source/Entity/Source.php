<?php

declare(strict_types=1);

namespace AjroudSoftwares\AdminBundle\Source\Entity;

use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * A source of a record: a book, an article, a page. Texts cite it by its number, "[^2]". Given by Sources::of().
 */
#[ORM\Entity]
#[ORM\Table(name: 'admin_source')]
#[ORM\UniqueConstraint(name: 'admin_source_number', columns: ['admin', 'record', 'number'])]
class Source
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    protected ?int $id = null; // set by Doctrine

    #[ORM\Column(length: 255)]
    #[Assert\NotBlank]
    #[Assert\Length(max: 255)]
    public ?string $title = null;

    #[ORM\Column(length: 255, nullable: true)]
    #[Assert\Length(max: 255)]
    public ?string $author = null;

    #[ORM\Column(length: 255, nullable: true)]
    #[Assert\Length(max: 255)]
    public ?string $publisher = null;

    /** As people write it: "1377", "c. 1190", "3 May 2019". */
    #[ORM\Column(length: 64, nullable: true)]
    #[Assert\Length(max: 64)]
    public ?string $date = null;

    /** Where in the source: "vol. 2, p. 114". */
    #[ORM\Column(length: 255, nullable: true)]
    #[Assert\Length(max: 255)]
    public ?string $locator = null;

    #[ORM\Column(length: 2000, nullable: true)]
    #[Assert\Length(max: 2000)]
    #[Assert\Url(protocols: ['http', 'https'], requireTld: false)]
    public ?string $url = null;

    /** @internal made by the bundle */
    public function __construct(
        #[ORM\Column(length: 64)]
        public readonly string $admin,
        #[ORM\Column(length: 64)]
        public readonly string $record,
        #[ORM\Column]
        public readonly int $number,
    ) {
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    /** "Ibn Khaldun, The Muqaddimah, Princeton, 1377, p. 15". */
    public function __toString(): string
    {
        return implode(', ', array_filter([$this->author, $this->title, $this->publisher, $this->date, $this->locator], static fn (?string $part): bool => $part !== null && $part !== ''));
    }
}
