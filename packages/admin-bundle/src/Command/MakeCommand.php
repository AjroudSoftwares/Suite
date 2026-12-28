<?php

declare(strict_types=1);

namespace AjroudSoftwares\AdminBundle\Command;

use AjroudSoftwares\AdminBundle\Field\Field;
use AjroudSoftwares\AdminBundle\Field\FieldGuesser;
use AjroudSoftwares\AdminBundle\Field\FieldType;
use Doctrine\ORM\Mapping\ClassMetadata;
use Doctrine\Persistence\ManagerRegistry;
use Symfony\Component\Console\Attribute\Argument;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Attribute\Option;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Writes an admin class for an entity with its guessed fields spelled out, ready to edit
 * (docs/reference/console-commands.md). The generated class behaves exactly like an empty one.
 *
 * @internal
 */
#[AsCommand('admin:make', 'Generate an admin class for an entity, with its guessed fields written out')]
final readonly class MakeCommand
{
    public function __construct(
        private ManagerRegistry $doctrine,
        private FieldGuesser $guesser,
        #[Autowire('%kernel.project_dir%')] private string $projectDir,
    ) {
    }

    public function __invoke(
        SymfonyStyle $io,
        #[Argument('Entity class, or its short name in App\Entity (e.g. "Article")')] string $entity,
        #[Option('Namespace of the generated class')] string $namespace = 'App\Admin',
        #[Option('Menu section of the admin')] ?string $group = null,
        #[Option('Menu icon, "prefix:name"')] ?string $icon = null,
        #[Option('Print the class instead of writing it')] bool $dryRun = false,
    ): int {
        $class = class_exists($entity) ? $entity : 'App\Entity\\' . $entity;
        $metadata = class_exists($class) ? $this->doctrine->getManagerForClass($class)?->getClassMetadata($class) : null;
        if (!$metadata instanceof ClassMetadata) {
            $io->error(\sprintf('"%s" is not a Doctrine entity.', $entity));

            return 1;
        }
        $short = $metadata->getReflectionClass()->getShortName();
        $code = $this->render($metadata, $short . 'Admin', trim($namespace, '\\'), $group, $icon);
        if ($dryRun) {
            $io->writeln($code);

            return 0;
        }
        $file = \sprintf('%s/src/%s/%sAdmin.php', $this->projectDir, str_replace('\\', '/', (string) preg_replace('/^App\\\\?/', '', trim($namespace, '\\'))), $short);
        if (is_file($file)) {
            $io->error(\sprintf('%s already exists.', $file));

            return 1;
        }
        @mkdir(\dirname($file), 0777, true);
        file_put_contents($file, $code);
        $io->success(\sprintf('Created %s. Open /<admin prefix>/%s; edit fields() to adjust (docs/how-to/create-an-admin.md).', $file, strtolower((string) preg_replace('/(?<!^)[A-Z]/', '-$0', $short))));

        return 0;
    }

    /** @param ClassMetadata<object> $metadata */
    private function render(ClassMetadata $metadata, string $className, string $namespace, ?string $group, ?string $icon): string
    {
        $imports = [
            'AjroudSoftwares\AdminBundle\Attribute\AsAdmin',
            'AjroudSoftwares\AdminBundle\Field\Fields',
            'AjroudSoftwares\AdminBundle\Resource\Admin',
            $metadata->getName(),
        ];
        $lines = [];
        foreach ($this->guesser->all($metadata) as $field) {
            [$line, $import] = $this->line($field);
            $lines[] = '        ' . $line;
            if ($import !== null) {
                $imports[] = $import;
            }
        }
        $imports = array_unique($imports);
        sort($imports);
        $arguments = [(new \ReflectionClass($metadata->getName()))->getShortName() . '::class'];
        foreach (['group' => $group, 'icon' => $icon] as $name => $value) {
            if ($value !== null) {
                $arguments[] = \sprintf("%s: '%s'", $name, addslashes($value));
            }
        }

        return "<?php\n\ndeclare(strict_types=1);\n\nnamespace " . $namespace . ";\n\n"
            . implode('', array_map(static fn (string $import): string => 'use ' . $import . ";\n", $imports))
            . "\n#[AsAdmin(" . implode(', ', $arguments) . ")]\nfinal class " . $className . " extends Admin\n{\n"
            . "    public function fields(Fields \$fields): void\n    {\n" . implode("\n", $lines) . "\n    }\n}\n";
    }

    /** @return array{string, ?string} the fields() line, and a class to import */
    private function line(Field $field): array
    {
        $method = match ($field->type) {
            FieldType::DateTime => 'dateTime',
            FieldType::RichText => 'richText',
            FieldType::Blocks => 'blocks',
            default => $field->type->value,
        };
        $choices = $field->getChoices();
        if ($field->type === FieldType::Choice && \is_string($choices)) {
            return [\sprintf("\$fields->choice('%s', %s::class);", $field->name, (new \ReflectionClass($choices))->getShortName()), $choices];
        }
        if ($field->type === FieldType::Id && $field->name === 'id') {
            return ['$fields->id();', null];
        }

        return [\sprintf("\$fields->%s('%s');", $method, $field->name), null];
    }
}
