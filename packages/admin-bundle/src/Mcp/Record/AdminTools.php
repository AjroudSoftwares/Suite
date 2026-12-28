<?php

declare(strict_types=1);

namespace AjroudSoftwares\AdminBundle\Mcp\Record;

use AjroudSoftwares\AdminBundle\Change\HeldChanges;
use AjroudSoftwares\AdminBundle\Config\Action;
use AjroudSoftwares\AdminBundle\Datagrid\ListQuery;
use AjroudSoftwares\AdminBundle\Field\Field;
use AjroudSoftwares\AdminBundle\Field\FieldType;
use AjroudSoftwares\AdminBundle\Field\Page;
use AjroudSoftwares\AdminBundle\Form\TranslationFields;
use AjroudSoftwares\AdminBundle\Mcp\AccessLevel;
use AjroudSoftwares\AdminBundle\Mcp\CurrentAgent;
use AjroudSoftwares\AdminBundle\Mcp\Server\ToolGate;
use AjroudSoftwares\AdminBundle\Mcp\Tool;
use AjroudSoftwares\AdminBundle\Mcp\ToolError;
use AjroudSoftwares\AdminBundle\Mcp\ToolProvider;
use AjroudSoftwares\AdminBundle\Publishing\RecordStates;
use AjroudSoftwares\AdminBundle\Publishing\TransitionRefused;
use AjroudSoftwares\AdminBundle\Publishing\Transitions;
use AjroudSoftwares\AdminBundle\Resource\AdminResource;
use AjroudSoftwares\AdminBundle\Resource\ResourceRegistry;
use AjroudSoftwares\AdminBundle\Twig\LabelTranslator;
use Symfony\Component\HttpFoundation\Request;

/**
 * The tools of each admin a person opened: list, get, create, update, and submit when it has a workflow. Never delete,
 * never publish.
 *
 * @internal
 */
final readonly class AdminTools implements ToolProvider
{
    public function __construct(
        private ResourceRegistry $registry,
        private ToolGate $gate,
        private ListQuery $lists,
        private RecordFields $fields,
        private RecordReader $reader,
        private RecordWriter $writer,
        private HeldChanges $held,
        private CurrentAgent $agent,
        private TranslationFields $translations,
        private LabelTranslator $labels,
        private ?Transitions $transitions = null,
        private ?RecordStates $states = null,
    ) {
    }

    public static function toolName(string $admin, string $verb): string
    {
        return str_replace('-', '_', $admin) . '_' . $verb;
    }

    public static function unknownRecord(AdminResource $resource, string $id): ToolError
    {
        return new ToolError(\sprintf('No "%s" record has the id "%s". Find ids with %s.', $resource->name(), mb_substr($id, 0, 64), self::toolName($resource->name(), 'list')));
    }

    public function tools(): iterable
    {
        foreach ($this->registry->all() as $name => $metadata) {
            $level = $this->gate->level($name);
            if ($level === AccessLevel::None) {
                continue; // closed: nothing of it is even described
            }
            $resource = $this->registry->get($name);
            $label = $this->labels->resource($metadata);
            $id = ['id' => ['type' => 'string', 'description' => 'Id of the record']];

            yield self::tool($resource, $label, 'list', 'list', \sprintf('Lists and searches "%s", %d per page, with their main fields. Use %s for every field and language.', $label, $resource->config->getPerPage(), self::toolName($name, 'get')), fn (array $a): array => $this->list($resource, $a), $this->listProperties($resource), [], Action::Index);
            yield self::tool($resource, $label, 'get', 'read', \sprintf('Reads one record of "%s": every field, every language.', $label), fn (array $a): array => $this->get($resource, $a), $id, ['id'], Action::Detail);
            if (!$level->includes(AccessLevel::Draft)) {
                continue;
            }
            $workflow = $resource->config->getPublishing() !== null;
            $public = $level === AccessLevel::Write && !$workflow ? 'It is saved at once.' : 'What would be public is not saved: it waits for a person, and the answer has the link to give them.';
            yield self::tool($resource, $label, 'create', 'create', \sprintf('Creates a record of "%s". %s', $label, $public), fn (array $a): array => $this->write($resource, null, $a), ['values' => $this->valuesSchema($resource, true)], ['values'], Action::New);
            yield self::tool($resource, $label, 'update', 'change', \sprintf('Changes a record of "%s". Send only the fields to change; read the record first. %s', $label, $public), fn (array $a): array => $this->write($resource, self::text($a['id'] ?? ''), $a), $id + ['values' => $this->valuesSchema($resource, false)], ['id', 'values'], Action::Edit);
            if ($workflow && $this->transitions?->isOpenToAll($resource, Transitions::SUBMIT) === true) {
                $locales = $this->transitions->locales($resource);
                yield self::tool($resource, $label, 'submit', 'submit for review', \sprintf('Sends a record of "%s" to review once it is ready. A person then publishes it: no tool does.', $label), fn (array $a): array => $this->submit($resource, $a), $id + (\count($locales) > 1 ? ['locale' => ['type' => 'string', 'enum' => $locales, 'description' => 'Language to submit']] : []), \count($locales) > 1 ? ['id', 'locale'] : ['id'], Action::Edit);
            }
        }
    }

    /**
     * @param \Closure(array<string, mixed>): array<string, mixed> $handler
     * @param array<string, array<string, mixed>>                  $properties
     * @param list<string>                                         $required
     */
    private static function tool(AdminResource $resource, string $label, string $verb, string $title, string $description, \Closure $handler, array $properties, array $required, Action $action): Tool
    {
        $readOnly = $action === Action::Index || $action === Action::Detail;

        return new Tool(
            self::toolName($resource->name(), $verb),
            $description,
            $handler,
            $properties,
            $required,
            readOnly: $readOnly,
            title: $label . ': ' . $title,
            role: $resource->metadata->attribute($action),
            subject: $resource->name(),
            level: $readOnly ? AccessLevel::Read : AccessLevel::Draft,
        );
    }

    /**
     * @param array<string, mixed> $arguments
     *
     * @return array<string, mixed>
     */
    private function list(AdminResource $resource, array $arguments): array
    {
        $this->translations->prepare();
        $filters = \is_array($arguments['filters'] ?? null) ? $arguments['filters'] : [];
        $known = $this->filters($resource);
        $unknown = array_diff_key($filters, $known);
        if ($unknown !== []) {
            throw new ToolError(\sprintf('Unknown filter: %s. Accepted: %s.', implode(', ', array_keys($unknown)), implode(', ', array_keys($known)) ?: 'none'));
        }
        $query = ['q' => $arguments['search'] ?? '', 'page' => $arguments['page'] ?? 1, 'filter' => []];
        foreach ($filters as $name => $value) {
            $query['filter'][$name] = \is_bool($value) ? ($value ? '1' : '0') : self::text($value);
        }
        $list = $this->lists->list($resource, new Request($query));
        $applied = array_diff_key($filters, $list->filters);
        if ($applied !== []) {
            throw new ToolError(\sprintf('These filters have a value that does not exist: %s.', implode(', ', array_keys($applied))));
        }

        return [
            'total' => $list->total,
            'page' => $list->page,
            'pages' => max(1, (int) ceil($list->total / $list->perPage)),
            'records' => array_map(fn (object $record): array => $this->reader->summary($resource, $record), $list->items),
        ];
    }

    /**
     * @param array<string, mixed> $arguments
     *
     * @return array<string, mixed>
     */
    private function get(AdminResource $resource, array $arguments): array
    {
        $this->translations->prepare();
        $id = self::text($arguments['id'] ?? '');
        $record = $this->lists->find($resource, $id) ?? throw self::unknownRecord($resource, $id);
        $pending = $this->gate->level($resource->name())->includes(AccessLevel::Draft) ? $this->held->pending($resource->name(), $id, $this->agent->username(), $this->agent->app()) : null;

        return $this->reader->read($resource, $record)
            + ($resource->config->getPublishing() !== null && $this->states !== null ? ['states' => $this->states->places($resource, $record)] : [])
            + ($pending !== null ? ['your_change_waiting_for_a_person' => array_map(RecordInput::nameOf(...), array_keys($pending->values))] : []);
    }

    /**
     * @param array<string, mixed> $arguments
     *
     * @return array<string, mixed>
     */
    private function write(AdminResource $resource, ?string $id, array $arguments): array
    {
        $this->translations->prepare();

        return $this->writer->write($resource, $id, \is_array($arguments['values'] ?? null) ? $arguments['values'] : []);
    }

    /**
     * @param array<string, mixed> $arguments
     *
     * @return array<string, mixed>
     */
    private function submit(AdminResource $resource, array $arguments): array
    {
        $this->translations->prepare();
        $id = self::text($arguments['id'] ?? '');
        $record = $this->lists->find($resource, $id) ?? throw self::unknownRecord($resource, $id);
        $locale = self::text($arguments['locale'] ?? '');
        if ($locale === '' && \count($this->transitions?->locales($resource) ?? []) > 1) {
            throw new ToolError('Say which language to submit: "locale".');
        }
        try {
            $this->transitions?->apply($resource, $record, Transitions::SUBMIT, $locale ?: $this->translations->defaultLocale());
        } catch (TransitionRefused $e) {
            throw new ToolError($e->getMessage());
        }

        return ['id' => $id, 'states' => $this->states?->places($resource, $record)];
    }

    /** @return array<string, array<string, mixed>> */
    private function listProperties(AdminResource $resource): array
    {
        $filters = $this->filters($resource);

        return [
            'search' => ['type' => 'string', 'description' => 'Text to find, in any language'],
            'page' => ['type' => 'integer', 'minimum' => 1],
        ] + ($filters !== [] ? ['filters' => ['type' => 'object', 'properties' => $filters, 'additionalProperties' => false]] : []);
    }

    /** @return array<string, array<string, mixed>> choice, yes/no and relation filters of the list page */
    private function filters(AdminResource $resource): array
    {
        $filters = [];
        foreach ($resource->fieldsOn(Page::Filter) as $field) {
            if (\in_array($field->type, [FieldType::Choice, FieldType::Boolean, FieldType::Relation], true) && $this->fields->isReadable($resource, $field)) {
                $filters[$field->name] = ['type' => $field->type === FieldType::Boolean ? 'boolean' : 'string', 'description' => $this->filterHelp($field)];
            }
        }

        return $filters;
    }

    private function filterHelp(Field $field): string
    {
        $choices = $field->getChoices();

        return match (true) {
            $field->type === FieldType::Relation => 'Id of the related record',
            \is_string($choices) => 'One of: ' . implode(', ', array_map(static fn (\BackedEnum $case): string => (string) $case->value, $choices::cases())),
            default => $choices !== null ? 'One of: ' . implode(', ', array_keys($choices)) : 'Yes or no',
        };
    }

    /** @return array<string, mixed> */
    private function valuesSchema(AdminResource $resource, bool $creating): array
    {
        return ['type' => 'object', 'description' => 'Fields and their new values', 'properties' => (object) $this->fields->schema($resource, $creating), 'additionalProperties' => false];
    }

    private static function text(mixed $value): string
    {
        return \is_scalar($value) ? (string) $value : '';
    }
}
