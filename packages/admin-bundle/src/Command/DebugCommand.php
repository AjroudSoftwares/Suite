<?php

declare(strict_types=1);

namespace AjroudSoftwares\AdminBundle\Command;

use AjroudSoftwares\AdminBundle\Config\Action;
use AjroudSoftwares\AdminBundle\Field\Page;
use AjroudSoftwares\AdminBundle\Resource\ResourceRegistry;
use AjroudSoftwares\AdminBundle\Twig\TemplateResolver;
use Symfony\Component\Console\Attribute\Argument;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Attribute\Option;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Shows what the bundle resolved: the admins, or one admin's fields, routes, security attributes and templates.
 * --format=json gives the same data for scripts and AI agents (docs/reference/console-commands.md).
 *
 * @internal
 */
#[AsCommand('admin:debug', 'Show the admins, or how one admin is resolved (fields, routes, templates)')]
final readonly class DebugCommand
{
    public function __construct(
        private ResourceRegistry $registry,
        private TemplateResolver $templates,
    ) {
    }

    public function __invoke(
        SymfonyStyle $io,
        #[Argument('Admin name, as in the URL (e.g. "feed-category")')] ?string $admin = null,
        #[Option('Output format: txt or json')] string $format = 'txt',
    ): int {
        if ($admin === null) {
            $overview = $this->overview();
            if ($format === 'json') {
                $io->writeln(self::json($overview));
            } else {
                $io->table(['Name', 'Entity', 'Label', 'Group', 'Role'], array_map(array_values(...), $overview));
            }

            return 0;
        }
        $data = $this->details($admin);
        if ($format === 'json') {
            $io->writeln(self::json($data));

            return 0;
        }
        $io->section('Admin');
        $io->definitionList(...array_map(static fn (string $key, mixed $value): array => [$key => self::text($value)], array_keys($data['admin']), $data['admin']));
        $io->section('Fields');
        $io->table(['Name', 'Type', 'Pages', 'Sortable', 'Searchable', 'Translatable', 'Template candidates'], array_map(static fn (array $f): array => array_map(self::text(...), array_values($f)), $data['fields']));
        $io->section('Actions');
        $io->table(['Action', 'Enabled', 'Route', 'Security attribute'], array_map(static fn (array $a): array => array_map(self::text(...), array_values($a)), $data['actions']));
        $io->section('Page templates (first existing wins)');
        $io->table(['Page', 'Candidates'], array_map(static fn (array $t): array => array_map(self::text(...), array_values($t)), $data['templates']));

        return 0;
    }

    private static function json(mixed $data): string
    {
        return (string) json_encode($data, \JSON_PRETTY_PRINT | \JSON_UNESCAPED_SLASHES | \JSON_UNESCAPED_UNICODE);
    }

    private static function text(mixed $value): string
    {
        return match (true) {
            \is_array($value) => implode("\n", array_map(self::text(...), $value)),
            \is_bool($value) => $value ? 'yes' : 'no',
            \is_scalar($value) => (string) $value,
            default => '',
        };
    }

    /** @return list<array<string, string|null>> */
    private function overview(): array
    {
        return array_values(array_map(static fn ($m): array => [
            'name' => $m->name,
            'entity' => $m->entity,
            'label' => $m->label,
            'group' => $m->group,
            'role' => $m->role,
        ], $this->registry->all()));
    }

    /**
     * @return array{admin: array<string, mixed>, fields: list<array<string, mixed>>, actions: list<array<string, mixed>>, templates: list<array<string, mixed>>}
     */
    private function details(string $name): array
    {
        $resource = $this->registry->get($name);
        $metadata = $resource->metadata;
        $fields = [];
        foreach ($resource->fields as $field) {
            $fields[] = [
                'name' => $field->name,
                'type' => $field->type->value,
                'pages' => implode(',', array_map(static fn (Page $p): string => $p->value, array_filter(Page::cases(), $field->isOn(...)))),
                'sortable' => $field->isSortable(),
                'searchable' => $field->isSearchable(),
                'translatable' => $field->isTranslatable(),
                'template' => $this->templates->fieldCandidates($field, $name),
            ];
        }
        $actions = [];
        foreach (Action::cases() as $action) {
            $actions[] = [
                'action' => $action->value,
                'enabled' => $resource->isEnabled($action),
                'route' => $metadata->routeName($action),
                'attribute' => $metadata->attribute($action),
            ];
        }

        return [
            'admin' => ['name' => $name, 'class' => $resource->admin::class, 'entity' => $metadata->entity, 'label' => $metadata->label, 'singular' => $metadata->singular, 'group' => $metadata->group, 'role' => $metadata->role, 'per_page' => $resource->config->getPerPage(), 'default_sort' => ($resource->config->sortField() ?? 'identifier') . ' ' . $resource->config->sortDirection(), 'extensions' => implode(', ', array_map(static fn (object $e): string => $e::class, array_values($resource->extensions)))],
            'fields' => $fields,
            'actions' => $actions,
            'templates' => array_map(fn (string $page): array => ['page' => $page, 'candidates' => $this->templates->candidates($page, $name)], ['crud/index.html.twig', 'crud/form.html.twig', 'crud/detail.html.twig', 'crud/delete.html.twig']),
        ];
    }
}
