<?php

declare(strict_types=1);

namespace AjroudSoftwares\AdminBundle\Resource;

use AjroudSoftwares\AdminBundle\Config\AdminConfig;
use AjroudSoftwares\AdminBundle\Field\FieldGuesser;
use AjroudSoftwares\AdminBundle\Field\Fields;
use AjroudSoftwares\AdminBundle\Publishing\PublishingFields;
use AjroudSoftwares\AdminBundle\Translation\TranslatableAdapter;
use Doctrine\Persistence\ManagerRegistry;
use Doctrine\ORM\Mapping\ClassMetadata;
use Psr\Container\ContainerInterface;
use Symfony\Contracts\Service\ResetInterface;

/**
 * Every admin of the app. Metadata comes from the container (compiled from #[AsAdmin]); admin objects are created
 * on first use, and their fields() / configure() run once per request, followed by those of their extensions.
 *
 * @internal
 */
final class ResourceRegistry implements ResetInterface
{
    /** @var array<string, ResourceMetadata> */
    private array $metadata = [];
    /** @var array<string, AdminResource> */
    private array $resources = [];

    /**
     * @param list<string> $modules optional modules that are on ("publishing", "editing")
     * @param list<array{name: string, entity: class-string, label: string, singular: string, icon: ?string, group: ?string, role: ?string, order: int, serviceId: string, extensions?: list<string>, actions: list<array{name: string, method: string, scope: string, label: string, icon: ?string, confirm: bool, role: ?string, style: string, extension?: ?string}>}> $metadata
     */
    public function __construct(
        array $metadata,
        private readonly ContainerInterface $admins,
        private readonly ManagerRegistry $doctrine,
        private readonly FieldGuesser $guesser,
        private readonly TranslatableAdapter $translations,
        private readonly ?PublishingFields $publishing = null,
        private readonly array $modules = [],
    ) {
        foreach ($metadata as $data) {
            $this->metadata[$data['name']] = ResourceMetadata::fromArray($data);
        }
    }

    /** @return array<string, ResourceMetadata> by name, in menu order */
    public function all(): array
    {
        return $this->metadata;
    }

    public function hasModule(string $name): bool
    {
        return \in_array($name, $this->modules, true);
    }

    public function has(string $name): bool
    {
        return isset($this->metadata[$name]);
    }

    public function get(string $name): AdminResource
    {
        if (isset($this->resources[$name])) {
            return $this->resources[$name];
        }
        $metadata = $this->metadata[$name] ?? throw new \InvalidArgumentException(\sprintf('No admin named "%s". Known: %s.', $name, implode(', ', array_keys($this->metadata))));
        $admin = $this->admins->get($metadata->serviceId);
        \assert($admin instanceof Admin);

        $fields = new Fields($this->classMetadata($metadata->entity), $this->guesser, $this->translations->translatableFields($metadata->entity));
        $config = new AdminConfig();
        $extensions = [];
        foreach ($metadata->extensions as $id) {
            $extension = $this->admins->get($id);
            \assert($extension instanceof AdminExtension);
            $extensions[$id] = $extension;
        }
        $admin->fields($fields);
        $admin->configure($config);
        foreach ($extensions as $extension) {
            $extension->fields($fields);
            $extension->configure($config);
        }
        foreach (array_diff_key($config->neededModules(), array_flip($this->modules)) as $module => $setting) {
            throw new \LogicException(\sprintf('The admin "%s" calls $config->%s(): add "%s: true" under "ajroud_admin" in config/packages/ajroud_admin.yaml.', $name, $setting, $module));
        }
        if ($config->getSiteSearch() !== null && $config->getSiteSearch()->visible === null && $config->getPublishing() === null) {
            throw new \LogicException(\sprintf('The admin "%s" calls $config->siteSearch() without publishing(): say which records visitors may read, with visible: static fn (object $record, string $locale): bool => ….', $name));
        }
        $this->publishing?->prepare($config, $fields, $this->classMetadata($metadata->entity));

        return $this->resources[$name] = new AdminResource($metadata, $admin, $fields->lock(), $config->lock(), $extensions);
    }

    /** The admin managing this entity class (exactly, else a parent class), if any. */
    public function forEntity(object|string $entity): ?ResourceMetadata
    {
        $class = \is_object($entity) ? $entity::class : $entity;

        return array_find($this->metadata, static fn (ResourceMetadata $m): bool => $class === $m->entity)
            ?? array_find($this->metadata, static fn (ResourceMetadata $m): bool => is_a($class, $m->entity, true));
    }

    /**
     * @param class-string $class
     *
     * @return list<string> names of the admins of this class or of a parent of it
     */
    public function namesFor(string $class): array
    {
        return array_keys(array_filter($this->all(), static fn (ResourceMetadata $metadata): bool => is_a($class, $metadata->entity, true)));
    }

    /**
     * @param class-string $class
     *
     * @return ClassMetadata<object>
     */
    public function classMetadata(string $class): ClassMetadata
    {
        $metadata = $this->doctrine->getManagerForClass($class)?->getClassMetadata($class);
        if (!$metadata instanceof ClassMetadata) {
            throw new \LogicException(\sprintf('"%s" is not a Doctrine ORM entity.', $class));
        }

        return $metadata;
    }

    public function reset(): void
    {
        $this->resources = [];
    }
}
