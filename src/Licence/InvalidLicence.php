<?php

declare(strict_types=1);

namespace App\Licence;

/** A licence key that is malformed, not signed by us, or incomplete. The message is shown to admins. */
final class InvalidLicence extends \RuntimeException
{
}
