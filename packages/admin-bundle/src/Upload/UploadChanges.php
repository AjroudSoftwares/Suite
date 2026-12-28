<?php

declare(strict_types=1);

namespace AjroudSoftwares\AdminBundle\Upload;

/**
 * What the image inputs of one form changed in the storage.
 *
 * @internal
 */
final readonly class UploadChanges
{
    /**
     * @param list<string> $stored   new files: delete them if the record is not saved
     * @param array<string, string> $names of the new files on the user's computer, by stored value
     * @param list<string> $replaced files the record no longer uses: delete them once it is saved
     */
    public function __construct(public array $stored, public array $replaced, public array $names = [])
    {
    }
}
