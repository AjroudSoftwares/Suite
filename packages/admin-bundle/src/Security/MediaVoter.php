<?php

declare(strict_types=1);

namespace AjroudSoftwares\AdminBundle\Security;

use AjroudSoftwares\AdminBundle\Config\Action;
use AjroudSoftwares\AdminBundle\Resource\ResourceRegistry;
use AjroudSoftwares\AdminBundle\Upload\RecordFiles;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\AccessDecisionManagerInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Vote;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;

/**
 * Who uses the media library: those who may create or edit records of an admin with an image field.
 *
 * @extends Voter<string, mixed>
 *
 * @internal
 */
final class MediaVoter extends Voter
{
    public const string ATTRIBUTE = 'ADMIN_MEDIA_LIBRARY';

    public function __construct(private readonly ResourceRegistry $registry, private readonly RecordFiles $files, private readonly AccessDecisionManagerInterface $decisions)
    {
    }

    protected function supports(string $attribute, mixed $subject): bool
    {
        return $attribute === self::ATTRIBUTE;
    }

    protected function voteOnAttribute(string $attribute, mixed $subject, TokenInterface $token, ?Vote $vote = null): bool
    {
        foreach ($this->registry->all() as $name => $metadata) {
            if ($this->files->columnsOf($name) !== [] && ($this->decisions->decide($token, [$metadata->attribute(Action::Edit)]) || $this->decisions->decide($token, [$metadata->attribute(Action::New)]))) {
                return true;
            }
        }

        return false;
    }
}
