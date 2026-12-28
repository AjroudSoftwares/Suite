<?php

declare(strict_types=1);

namespace AjroudSoftwares\AdminBundle\Mcp;

use AjroudSoftwares\AdminBundle\Config\Action;
use AjroudSoftwares\AdminBundle\Resource\ResourceRegistry;
use AjroudSoftwares\AdminBundle\Twig\LabelTranslator;

/**
 * One permission per admin.
 *
 * @internal
 */
final readonly class AdminSubjects implements PermissionSubjects
{
    public function __construct(private ResourceRegistry $registry, private LabelTranslator $labels)
    {
    }

    public function subjects(): array
    {
        $subjects = [];
        foreach ($this->registry->all() as $name => $metadata) {
            $resource = $this->registry->get($name);
            $writable = $resource->isEnabled(Action::New) || $resource->isEnabled(Action::Edit);
            $subjects[$name] = [
                'label' => $this->labels->resource($metadata),
                'levels' => $writable ? AccessLevel::cases() : [AccessLevel::None, AccessLevel::Read],
            ];
        }

        return $subjects;
    }
}
