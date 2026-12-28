<?php

declare(strict_types=1);

namespace AjroudSoftwares\AdminBundle\Comment;

use AjroudSoftwares\AdminBundle\Config\Action;
use AjroudSoftwares\AdminBundle\Resource\AdminResource;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;

/**
 * Who reads and writes remarks: those who see the record and may edit or publish records of this admin.
 *
 * @internal
 */
final readonly class CommentAccess
{
    public function __construct(private AuthorizationCheckerInterface $authorization)
    {
    }

    public function isGranted(AdminResource $resource): bool
    {
        $metadata = $resource->metadata;

        return $resource->config->hasComments() && $this->authorization->isGranted($metadata->attribute(Action::Detail))
            && ($this->authorization->isGranted($metadata->attribute(Action::Edit)) || $this->authorization->isGranted($metadata->publishAttribute()));
    }
}
