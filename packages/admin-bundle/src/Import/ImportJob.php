<?php

declare(strict_types=1);

namespace AjroudSoftwares\AdminBundle\Import;

/**
 * An import handed to BackgroundImports::start(): the admin, the table read from the file, the checked settings, the
 * file name, the profile in use and the user who started it.
 */
final readonly class ImportJob
{
    /**
     * @param list<string>       $header
     * @param list<list<string>> $rows
     */
    public function __construct(
        public string $admin,
        public array $header,
        public array $rows,
        public ImportSettings $settings,
        public string $file,
        public ?string $profile,
        public ?string $user,
    ) {
    }
}
