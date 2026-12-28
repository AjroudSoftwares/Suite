<?php

declare(strict_types=1);

namespace AjroudSoftwares\AdminBundle\Mcp\OAuth;

/**
 * An app that cannot be trusted; the message says why, for the person setting it up.
 *
 * @internal
 */
final class InvalidClient extends \RuntimeException
{
}
