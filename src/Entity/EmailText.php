<?php

declare(strict_types=1);

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;

/**
 * Paramètres → Email texts: the subject and message an admin wrote for one kind of email (App\Service\Billing\EmailTexts::KINDS)
 * in one language, in place of the built-in text. Empty = the built-in text.
 */
#[ORM\Entity]
#[ORM\Table(name: 'email_text')]
#[ORM\UniqueConstraint(name: 'email_text_kind_locale', columns: ['kind', 'locale'])]
class EmailText
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 30)]
    private string $kind;

    #[ORM\Column(length: 5)]
    private string $locale;

    #[ORM\Column(length: 255, nullable: true)]
    private ?string $subject = null;

    #[ORM\Column(type: 'text', nullable: true)]
    private ?string $body = null;

    public function __construct(string $kind, string $locale)
    {
        $this->kind = $kind;
        $this->locale = $locale;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getKind(): string
    {
        return $this->kind;
    }

    public function getLocale(): string
    {
        return $this->locale;
    }

    public function getSubject(): ?string
    {
        return $this->subject;
    }

    public function setSubject(?string $subject): static
    {
        $this->subject = trim((string) $subject) !== '' ? trim((string) $subject) : null;

        return $this;
    }

    public function getBody(): ?string
    {
        return $this->body;
    }

    public function setBody(?string $body): static
    {
        $this->body = trim((string) $body) !== '' ? trim(str_replace("\r\n", "\n", (string) $body)) : null;

        return $this;
    }
}
