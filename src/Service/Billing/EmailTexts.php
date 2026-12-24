<?php

declare(strict_types=1);

namespace App\Service\Billing;

use App\Entity\EmailText;
use Doctrine\DBAL\Exception\TableNotFoundException;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Contracts\Service\ResetInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * The subject and message of the emails that send a document (DocumentSender, StatementSender, PurchaseOrderSender): the text an admin
 * wrote in Paramètres → Email texts for that language (EmailText), else the built-in one (document.mail.*).
 * Placeholders: %ref%, %total%, %due%, %client%.
 */
final class EmailTexts implements ResetInterface
{
    public const array KINDS = ['quote', 'follow_up', 'invoice', 'reminder', 'statement', 'purchase_order'];
    public const array PLACEHOLDERS = ['%ref%', '%total%', '%due%', '%client%'];

    /** @var array<string, array<string, EmailText>> by locale and kind */
    private array $loaded = [];

    public function __construct(private readonly EntityManagerInterface $em, private readonly TranslatorInterface $translator)
    {
    }

    /** @param array<string, string> $params */
    public function subject(string $kind, array $params, string $locale): string
    {
        $text = $this->of($locale)[$kind] ?? null;

        return $text?->getSubject() !== null ? strtr($text->getSubject(), $params) : $this->builtIn('subject', $kind, $params, $locale);
    }

    /** @param array<string, string> $params */
    public function body(string $kind, array $params, string $locale): string
    {
        $text = $this->of($locale)[$kind] ?? null;

        return $text?->getBody() !== null ? strtr($text->getBody(), $params) : $this->builtIn('body', $kind, $params, $locale);
    }

    /** The built-in text, placeholders left in (shown as the default on the settings page). */
    public function default(string $part, string $kind, string $locale): string
    {
        return $this->builtIn($part, $kind, [], $locale);
    }

    /**
     * What admins wrote for a language.
     *
     * @return array<string, EmailText> by kind
     */
    public function of(string $locale): array
    {
        if (!isset($this->loaded[$locale])) {
            $this->loaded[$locale] = [];
            try {
                foreach ($this->em->getRepository(EmailText::class)->findBy(['locale' => $locale]) as $text) {
                    $this->loaded[$locale][$text->getKind()] = $text;
                }
            } catch (TableNotFoundException) {
                // Before its migration has run: the built-in texts.
            }
        }

        return $this->loaded[$locale];
    }

    /** Saves a language's texts; an empty subject and message brings the built-in text back. */
    public function save(string $locale, string $kind, ?string $subject, ?string $body): void
    {
        $text = $this->of($locale)[$kind] ?? new EmailText($kind, $locale);
        $text->setSubject($subject)->setBody($body);
        if ($text->getSubject() === null && $text->getBody() === null) {
            if ($text->getId() !== null) {
                $this->em->remove($text);
            }
            unset($this->loaded[$locale][$kind]);

            return;
        }
        $this->em->persist($text);
        $this->loaded[$locale][$kind] = $text;
    }

    public function reset(): void
    {
        $this->loaded = [];
    }

    /** @param array<string, string> $params */
    private function builtIn(string $part, string $kind, array $params, string $locale): string
    {
        return $this->translator->trans('document.mail.' . $part . '_' . $kind, $params, 'messages', $locale);
    }
}
