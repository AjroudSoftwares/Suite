<?php

declare(strict_types=1);

namespace AjroudSoftwares\AdminBundle\Publishing;

use AjroudSoftwares\AdminBundle\Config\Action;
use AjroudSoftwares\AdminBundle\Mcp\CurrentAgent;
use AjroudSoftwares\AdminBundle\Resource\AdminResource;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;

/**
 * Whether the current user may publish the records of an admin. An AI app never may, whoever approved it.
 *
 * @internal
 */
final readonly class PublishRight
{
    public function __construct(private AuthorizationCheckerInterface $authorization, private ?CurrentAgent $agent = null)
    {
    }

    public function mayPublish(AdminResource $resource): bool
    {
        return $this->agent?->grantId() === null && $this->authorization->isGranted($resource->metadata->publishAttribute());
    }

    public function mayEdit(AdminResource $resource): bool
    {
        return $this->authorization->isGranted($resource->metadata->attribute(Action::Edit));
    }
}
