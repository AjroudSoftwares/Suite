<?php

declare(strict_types=1);

namespace AjroudSoftwares\AdminBundle\Command;

use AjroudSoftwares\AdminBundle\Datagrid\ListQuery;
use AjroudSoftwares\AdminBundle\Media\MediaLibrary;
use AjroudSoftwares\AdminBundle\Resource\ResourceRegistry;
use AjroudSoftwares\AdminBundle\Upload\RecordFiles;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * For images uploaded before the library existed. Can run again.
 *
 * @internal
 */
#[AsCommand('admin:media:index', 'Put the images that records already use into the media library')]
final readonly class MediaIndexCommand
{
    public function __construct(private ResourceRegistry $registry, private ListQuery $lists, private RecordFiles $files, private MediaLibrary $library)
    {
    }

    public function __invoke(SymfonyStyle $io): int
    {
        $done = 0;
        foreach (array_keys($this->registry->all()) as $name) {
            $resource = $this->registry->get($name);
            foreach ($this->files->columnsOf($name) as $column) {
                $values = $this->lists->manager($resource)->createQueryBuilder()->select("DISTINCT r.$column")->from($resource->metadata->entity, 'r')
                    ->where("r.$column IS NOT NULL")->getQuery()->getSingleColumnResult();
                foreach ($values as $file) {
                    if (\is_string($file) && $file !== '' && mb_strlen($file) <= 255 && $this->library->of($file) === null) {
                        $this->library->add($file);
                        ++$done;
                    }
                }
            }
        }
        $io->success(\sprintf('%d images added to the library.', $done));

        return 0;
    }
}
