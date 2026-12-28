<?php

declare(strict_types=1);

namespace AjroudSoftwares\AdminBundle\Editing;

use AjroudSoftwares\AdminBundle\Editing\Entity\OpenForm;
use AjroudSoftwares\AdminBundle\Form\FormValues;
use Symfony\Component\Form\FormInterface;

/**
 * What the form page needs to know about the other people who edit the record, and about unsaved text.
 *
 * @internal
 */
final readonly class EditSession
{
    /**
     * @param list<string> $conflicts inputs somebody else changed since the form was opened, and this person too
     * @param string|null  $by        who did, when the history knows it
     * @param list<string> $others    people who have the record open
     * @param OpenForm|null $unsaved  what this person typed and did not save
     * @param bool         $restored  the form shows it
     */
    public function __construct(
        public string $id,
        public string $version,
        public array $conflicts,
        public ?string $by,
        public array $others,
        public ?OpenForm $unsaved,
        public bool $restored,
        public bool $autosave,
    ) {
    }

    /** @param FormInterface<object> $form after it read the request */
    public function fill(FormInterface $form): void
    {
        if ($this->restored && !$form->isSubmitted()) {
            FormValues::fill($form, $this->unsaved->values ?? []);
        }
    }

    public function mayBeSaved(): bool
    {
        return $this->conflicts === [];
    }
}
