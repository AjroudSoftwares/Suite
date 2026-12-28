<?php

declare(strict_types=1);

namespace AjroudSoftwares\AdminBundle\Command;

use AjroudSoftwares\AdminBundle\TwoFactor\Enrolments;
use Symfony\Component\Console\Attribute\Argument;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * For someone who lost both the phone and the recovery codes.
 *
 * @internal
 */
#[AsCommand('admin:two-factor:reset', 'Turn off the two-factor login of a user who lost their phone and recovery codes')]
final readonly class TwoFactorResetCommand
{
    public function __construct(private Enrolments $enrolments)
    {
    }

    public function __invoke(SymfonyStyle $io, #[Argument('What the user types to log in')] string $user): int
    {
        if ($this->enrolments->reset($user) === 0) {
            $io->error(\sprintf('"%s" has no two-factor login.', $user));

            return 1;
        }
        $io->success(\sprintf('"%s" now logs in with the password alone, and can set it up again.', $user));

        return 0;
    }
}
