<?php

declare(strict_types=1);

namespace App\Twig;

use App\Entity\Attachment;
use App\Entity\Note;
use App\Service\Attachments;
use App\Service\Notes;
use Twig\Attribute\AsTwigFunction;

/** The notes and files cards of every record's page (templates/backoffice/_notes.html.twig, _attachments.html.twig). */
final readonly class AttachmentExtension
{
    public function __construct(private Attachments $attachments, private Notes $notes)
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

    /** @return array{type: string, id: string, notes: list<Note>, changeable: bool}|null null: no card on this page */
    #[AsTwigFunction('backoffice_notes')]
    public function notes(object $record): ?array
    {
        $notes = $this->notes->of($record);
        $key = $this->notes->key($record);

        return $notes === null || $key === null ? null : [...$key, 'notes' => $notes, 'changeable' => $this->notes->isAllowed($key['type'], change: true)];
    }

    #[AsTwigFunction('backoffice_note_deletable')]
    public function noteDeletable(Note $note): bool
    {
        return $this->notes->canDelete($note);
    }
}
