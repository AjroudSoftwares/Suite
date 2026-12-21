<?php

declare(strict_types=1);

namespace App\Storage;

use Symfony\Component\HttpFoundation\HeaderUtils;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Sends a private file (Storages::files()) to an administrator. PDFs and photos open in the browser; anything else
 * (HTML, SVG…) could run code there, so it is downloaded.
 */
final class PrivateFileResponse extends StreamedResponse
{
    private const array VIEWABLE = ['application/pdf', 'image/png', 'image/jpeg', 'image/webp', 'image/gif', 'image/avif'];

    /** @param resource $stream */
    public function __construct($stream, string $name, string $mimeType)
    {
        parent::__construct(static function () use ($stream): void {
            fpassthru($stream);
            fclose($stream);
        });
        $viewable = \in_array($mimeType, self::VIEWABLE, true);
        $fallback = (string) preg_replace('/[^\x20-\x7E]|[%"\/\\\\]/', '_', $name);
        $this->headers->set('Content-Type', $viewable ? $mimeType : 'application/octet-stream');
        $this->headers->set('Content-Disposition', HeaderUtils::makeDisposition($viewable ? HeaderUtils::DISPOSITION_INLINE : HeaderUtils::DISPOSITION_ATTACHMENT, $name, $fallback));
        $this->headers->set('X-Content-Type-Options', 'nosniff');
        $this->headers->set('Cache-Control', 'private, no-store');
    }
}
