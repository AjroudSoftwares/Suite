<?php

declare(strict_types=1);

namespace AjroudSoftwares\AdminBundle\Media\Entity;

use AjroudSoftwares\AdminBundle\Datagrid\TextSearch;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * An image of the library, with what the site needs to show it properly. Given by MediaLibrary::of().
 */
#[ORM\Entity]
#[ORM\Table(name: 'admin_media')]
class Media
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    protected ?int $id = null; // set by Doctrine

    /** @var array<string, string> what the image shows, by language */
    #[ORM\Column]
    #[Assert\All([new Assert\Length(max: 500)])]
    private array $alts = [];

    #[ORM\Column(length: 255, nullable: true)]
    #[Assert\Length(max: 255)]
    public private(set) ?string $credit = null;

    #[ORM\Column(length: 255, nullable: true)]
    #[Assert\Length(max: 255)]
    public private(set) ?string $licence = null;

    /** Name, alternative texts and credit as TextSearch compares them. */
    #[ORM\Column(type: Types::TEXT)]
    public private(set) string $search;

    #[ORM\Column]
    public private(set) bool $described = false;

    /** @internal made by the bundle */
    public function __construct(
        /** What the image field of a record holds. */
        #[ORM\Column(length: 255, unique: true)]
        public readonly string $file,
        #[ORM\Column(length: 255)]
        public readonly string $name,
        #[ORM\Column(length: 180, nullable: true)]
        public readonly ?string $username = null,
        #[ORM\Column]
        public readonly \DateTimeImmutable $createdAt = new \DateTimeImmutable(),
    ) {
        $this->index();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    /** What the image shows, in this language; empty when nobody wrote it. */
    public function alt(string $locale): string
    {
        return $this->alts[$locale] ?? $this->alts[substr($locale, 0, 2)] ?? '';
    }

    /** @return array<string, string> */
    public function getAlts(): array
    {
        return $this->alts;
    }

    /**
     * @internal
     *
     * @param array<string, string|null> $alts by language
     */
    public function describe(array $alts, ?string $credit, ?string $licence): void
    {
        $this->alts = array_filter(array_map(static fn (?string $alt): string => trim($alt ?? ''), $alts), static fn (string $alt): bool => $alt !== '');
        $this->credit = $credit;
        $this->licence = $licence;
        $this->described = $this->alts !== [];
        $this->index();
    }

    private function index(): void
    {
        $this->search = TextSearch::normalize(implode("\n", [$this->name, $this->credit ?? '', ...array_values($this->alts)]));
    }
}
