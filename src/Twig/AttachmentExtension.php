<?php

declare(strict_types=1);

namespace App\Twig;

use App\Entity\Attachment;
use App\Service\Attachments;
use Twig\Attribute\AsTwigFunction;

/** The files card of every record's page (templates/backoffice/_attachments.html.twig). */
final readonly class AttachmentExtension
{
    public function __construct(private Attachments $attachments)
    {
    }

    /** @return array{type: string, id: string, files: list<Attachment>, changeable: bool}|null null: no card on this page */
    #[AsTwigFunction('backoffice_attachments')]
    public function attachments(object $record): ?array
    {
        $files = $this->attachments->of($record);
        $key = $this->attachments->key($record);

        return $files === null || $key === null ? null : [...$key, 'files' => $files, 'changeable' => $this->attachments->isAllowed($key['type'], change: true)];
    }
}
