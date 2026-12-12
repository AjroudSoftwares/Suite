<?php

declare(strict_types=1);

namespace App\Command;

use App\Api\ContentResources;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Output\OutputInterface;

/** Prints the field tables of docs/08-content-api.md section 4 (business data), from the same description the API uses. */
#[AsCommand(name: 'app:content-api:doc', description: 'Print the data API field mapping as Markdown (docs/08-content-api.md)')]
final readonly class ContentApiDocCommand
{
    private const CONTENT = ['service', 'article', 'project', 'sticky_flash', 'button'];

    public function __construct(private ContentResources $resources, private EntityManagerInterface $entityManager)
    {
    }

    public function __invoke(OutputInterface $output): int
    {
        foreach ($this->resources->all() as $name => $resource) {
            if (in_array($name, self::CONTENT, true)) {
                continue;
            }
            $metadata = $this->entityManager->getClassMetadata($resource['class']);
            $output->writeln(sprintf('### `%s`: table `%s`%s', $name, trim($metadata->getTableName(), '`'), ($resource['readonly'] ?? false) ? ' (read-only)' : ''));
            $output->writeln($resource['label'] . '.' . ($resource['required'] ? ' Required to create: `' . implode('`, `', $resource['required']) . '`.' : ''));
            $output->writeln('');
            $output->writeln('| Field | Column | Type | Notes |');
            $output->writeln('|---|---|---|---|');
            foreach ($resource['fields'] as $field => $spec) {
                $column = $metadata->hasField($field)
                    ? $metadata->getColumnName($field)
                    : match (true) {
                        $metadata->isSingleValuedAssociation($field) => $metadata->getSingleAssociationJoinColumnName($field),
                        $metadata->getAssociationMapping($field)->isManyToManyOwningSide() => 'table ' . $metadata->getAssociationMapping($field)->joinTable->name,
                        default => '(on the other table)',
                    };
                $type = $spec['type'] . (isset($spec['length']) ? " ({$spec['length']})" : '');
                $notes = array_filter([
                    isset($spec['class']) ? 'id(s) of `' . str_replace('|', '` or `', (string) $this->resources->nameOf($spec['class'])) . '`' : null,
                    ($spec['translatable'] ?? false) ? 'translated' : null,
                    ($spec['readonly'] ?? false) ? 'read-only' : null,
                ]);
                $output->writeln(sprintf('| `%s` | %s | %s | %s |', $field, str_starts_with($column, '(') ? $column : '`' . trim($column, '`') . '`', $type, implode(', ', $notes)));
            }
            $output->writeln('');
        }

        return Command::SUCCESS;
    }
}
