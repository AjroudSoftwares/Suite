<?php

declare(strict_types=1);

namespace AjroudSoftwares\AdminBundle\Publishing;

/**
 * A transition that cannot be made; the message is translated and meant for the user.
 *
 * @internal
 */
final class TransitionRefused extends \RuntimeException
{
}
