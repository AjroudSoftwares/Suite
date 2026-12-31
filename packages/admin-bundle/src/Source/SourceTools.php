<?php

declare(strict_types=1);

namespace AjroudSoftwares\AdminBundle\Source;

use AjroudSoftwares\AdminBundle\Config\Action;
use AjroudSoftwares\AdminBundle\Datagrid\ListQuery;
use AjroudSoftwares\AdminBundle\Form\TranslationFields;
use AjroudSoftwares\AdminBundle\Mcp\AccessLevel;
use AjroudSoftwares\AdminBundle\Mcp\Record\AdminTools;
use AjroudSoftwares\AdminBundle\Mcp\Server\ToolGate;
use AjroudSoftwares\AdminBundle\Mcp\Tool;
use AjroudSoftwares\AdminBundle\Mcp\ToolError;
use AjroudSoftwares\AdminBundle\Mcp\ToolProvider;
use AjroudSoftwares\AdminBundle\Publishing\LiveGuard;
use AjroudSoftwares\AdminBundle\Resource\AdminResource;
use AjroudSoftwares\AdminBundle\Resource\ResourceRegistry;
use AjroudSoftwares\AdminBundle\Source\Entity\Source;
use Symfony\Component\Validator\Validator\ValidatorInterface;

/**
 * For AI apps: the sources of a record, and one tool to add one to a draft. Loaded with the MCP module.
 *
 * @internal
 */
final readonly class SourceTools implements ToolProvider
{
    public function __construct(
        private ResourceRegistry $registry,
        private ToolGate $gate,
        private ListQuery $lists,
        private Sources $sources,
        private SourceEditor $editor,
        private ValidatorInterface $validator,
        private TranslationFields $translations,
        private ?LiveGuard $live = null,
    ) {
    }

    public function tools(): iterable
    {
        foreach ($this->registry->all() as $name => $metadata) {
            $level = $this->gate->level($name);
            if ($level === AccessLevel::None || $this->registry->get($name)->config->getSources() === null) {
                continue;
            }
            $resource = $this->registry->get($name);
            $id = ['id' => ['type' => 'string', 'description' => 'Id of the record']];

            yield new Tool(
                AdminTools::toolName($name, 'sources'),
                \sprintf('Lists the sources of a record of "%s". Its texts cite them by number: [^1].', $metadata->label),
                fn (array $a): array => ['sources' => array_map(self::describe(...), $this->sources->of($this->record($resource, $a)))],
                $id,
                ['id'],
                readOnly: true,
                role: $metadata->attribute(Action::Detail),
                subject: $name,
                level: AccessLevel::Read,
            );
            if (!$level->includes(AccessLevel::Draft)) {
                continue;
            }
            $fields = array_fill_keys(SourceType::FIELDS, ['type' => 'string']);
            $fields['locator']['description'] = 'Where in the source: volume, page, chapter';
            yield new Tool(
                AdminTools::toolName($name, 'add_source'),
                \sprintf('Adds a source to a record of "%s" that is not public. Only a source you really consulted: never invent one. Then cite it in the text with [^number]; where one is needed and you have none, write [source?].', $metadata->label),
                fn (array $a): array => $this->add($resource, $a),
                $id + $fields,
                ['id', 'title'],
                role: $metadata->attribute(Action::Edit),
                subject: $name,
                level: AccessLevel::Draft,
            );
        }
    }

    /**
     * @param array<string, mixed> $arguments
     *
     * @return array<string, mixed>
     */
    private function add(AdminResource $resource, array $arguments): array
    {
        $record = $this->record($resource, $arguments);
        $public = $resource->config->getPublishing() !== null
            ? $this->live?->touchesLive($resource, $record, [SourceEditor::INPUT]) === true
            : !$this->gate->level($resource->name())->includes(AccessLevel::Write) && $resource->config->agents()->isPublic($record);
        if ($public) {
            throw new ToolError('This record is public: only a person can change its sources. Give them the reference.');
        }
        $source = $this->editor->next($resource, $record);
        foreach (SourceType::FIELDS as $field) {
            $value = $arguments[$field] ?? null;
            $source->{$field} = \is_string($value) && trim($value) !== '' ? trim($value) : null;
        }
        $errors = [];
        foreach ($this->validator->validate($source) as $violation) {
            $errors[$violation->getPropertyPath()] = (string) $violation->getMessage();
        }
        if ($errors !== []) {
            throw new ToolError('Nothing was saved: these fields were refused.', ['fields' => $errors]);
        }
        $this->editor->save($resource, $record, $source);

        return self::describe($source) + ['cite_with' => '[^' . $source->number . ']'];
    }

    /** @param array<string, mixed> $arguments */
    private function record(AdminResource $resource, array $arguments): object
    {
        $this->translations->prepare();
        $id = \is_scalar($arguments['id'] ?? null) ? (string) $arguments['id'] : '';

        return $this->lists->find($resource, $id) ?? throw AdminTools::unknownRecord($resource, $id);
    }

    /** @return array<string, mixed> */
    private static function describe(Source $source): array
    {
        return ['number' => $source->number] + array_filter(array_combine(SourceType::FIELDS, array_map(static fn (string $field): mixed => $source->{$field}, SourceType::FIELDS)), static fn (mixed $value): bool => $value !== null);
    }
}
