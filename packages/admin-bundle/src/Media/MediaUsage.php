<?php

declare(strict_types=1);

namespace AjroudSoftwares\AdminBundle\Media;

use AjroudSoftwares\AdminBundle\Config\Action;
use AjroudSoftwares\AdminBundle\Datagrid\ListQuery;
use AjroudSoftwares\AdminBundle\Resource\AdminResource;
use AjroudSoftwares\AdminBundle\Resource\ResourceRegistry;
use AjroudSoftwares\AdminBundle\Twig\LabelTranslator;
use AjroudSoftwares\AdminBundle\Twig\ValueFormatter;
use AjroudSoftwares\AdminBundle\Upload\RecordFiles;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;

/**
 * The records whose image field holds a file, as far as the user may see them.
 *
 * @internal
 */
final readonly class MediaUsage
{
    private const int LIMIT = 20;

    public function __construct(
        private ResourceRegistry $registry,
        private ListQuery $lists,
        private RecordFiles $files,
        private LabelTranslator $labels,
        private ValueFormatter $values,
        private AuthorizationCheckerInterface $authorization,
        private UrlGeneratorInterface $urls,
    ) {
    }

    /** @return list<array{admin: string, record: string, url: string|null}> the latest ones of each admin */
    public function of(string $file): array
    {
        $found = [];
        foreach ($this->registry->all() as $name => $metadata) {
            if (!$this->authorization->isGranted($metadata->attribute(Action::Index))) {
                continue;
            }
            $resource = $this->registry->get($name);
            foreach ($this->files->columnsOf($name) as $column) {
                $manager = $this->lists->manager($resource);
                $order = [$manager->getClassMetadata($metadata->entity)->getSingleIdentifierFieldName() => 'DESC'];
                $records = $manager->getRepository($metadata->entity)->findBy([$column => $file], $order, self::LIMIT);
                foreach ($records as $record) {
                    $id = $this->lists->identifierValue($resource, $record);
                    if ($this->lists->find($resource, $id) !== null) { // not outside the admin's scope
                        $found[$name . ':' . $id] = ['admin' => $this->labels->resource($metadata), 'record' => $this->values->record($record), 'url' => $this->url($resource, $id)];
                    }
                }
            }
        }

        return array_values($found);
    }

    private function url(AdminResource $resource, string $id): ?string
    {
        foreach ([Action::Detail, Action::Edit] as $action) {
            if ($this->authorization->isGranted($resource->metadata->attribute($action))) {
                return $this->urls->generate($resource->metadata->routeName($action), ['id' => $id]);
            }
        }

        return null;
    }
}
