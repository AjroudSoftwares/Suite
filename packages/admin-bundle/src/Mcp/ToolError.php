<?php

declare(strict_types=1);

namespace AjroudSoftwares\AdminBundle\Mcp;

/** Thrown by a tool for a mistake the AI can correct: the message is sent to it, so say what to do instead. */
final class ToolError extends \RuntimeException
{
    /** @param array<string, mixed> $details added to the answer, for example the errors by field */
    public function __construct(string $message, public readonly array $details = [])
    {
        parent::__construct($message);
    }
}
