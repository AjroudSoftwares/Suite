<?php

declare(strict_types=1);

namespace AjroudSoftwares\AdminBundle\TwoFactor;

use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\AccessDecision;
use Symfony\Component\Security\Core\Authorization\AccessDecisionManagerInterface;
use Symfony\Component\Security\Core\Authorization\Voter\AuthenticatedVoter;

/**
 * Around Symfony's access decisions: a login without its code opens nothing, whatever the app's own voters say.
 *
 * @internal
 */
final readonly class PendingAccess implements AccessDecisionManagerInterface
{
    public function __construct(private AccessDecisionManagerInterface $inner)
    {
    }

    /** @param array<mixed> $attributes */
    public function decide(TokenInterface $token, array $attributes, mixed $object = null, ?AccessDecision $accessDecision = null): bool
    {
        if ($token instanceof PendingToken && $attributes !== [AuthenticatedVoter::PUBLIC_ACCESS]) {
            if ($accessDecision !== null) {
                $accessDecision->isGranted = false;
            }

            return false;
        }

        return $this->inner->decide($token, $attributes, $object, $accessDecision);
    }
}
