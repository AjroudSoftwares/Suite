<?php

declare(strict_types=1);

namespace App\Security\Voter;

use App\Service\Calendar;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\AccessDecisionManagerInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Vote;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;

/**
 * ADMIN_CALENDAR: the calendar page is for whoever may see one of the kinds of records it shows.
 *
 * @extends Voter<string, mixed>
 */
final class CalendarVoter extends Voter
{
    public const string ATTRIBUTE = 'ADMIN_CALENDAR';

    public function __construct(private readonly AccessDecisionManagerInterface $decisions)
    {
    }

    protected function supports(string $attribute, mixed $subject): bool
    {
        return $attribute === self::ATTRIBUTE;
    }

    protected function voteOnAttribute(string $attribute, mixed $subject, TokenInterface $token, ?Vote $vote = null): bool
    {
        foreach (Calendar::RESOURCES as $resource) {
            if ($this->decisions->decide($token, ['ADMIN_' . strtoupper($resource) . '_INDEX'])) {
                return true;
            }
        }

        return false;
    }
}
