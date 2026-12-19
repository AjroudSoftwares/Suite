<?php

declare(strict_types=1);

namespace AjroudSoftwares\AdminBundle\Export;

use Symfony\Component\HttpFoundation\Response;

/** An exported file: its content, a file name and its media type. */
final readonly class ExportFile
{
    public function __construct(
        public string $content,
        public string $filename,
        public string $mimeType,
        public int $rows,
    ) {
    }

    /** A download response. */
    public function response(): Response
    {
        return new Response($this->content, Response::HTTP_OK, [
            'Content-Type' => $this->mimeType,
            'Content-Disposition' => \sprintf('attachment; filename="%s"', $this->filename),
        ]);
    }
}
