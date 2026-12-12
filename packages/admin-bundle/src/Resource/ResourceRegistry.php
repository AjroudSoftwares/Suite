<?php

declare(strict_types=1);

namespace AjroudSoftwares\AdminBundle\Resource;

use AjroudSoftwares\AdminBundle\Config\AdminConfig;
use AjroudSoftwares\AdminBundle\Field\FieldGuesser;
use AjroudSoftwares\AdminBundle\Field\Fields;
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
     * @param list<array{name: string, entity: class-string, label: string, singular: string, icon: ?string, group: ?string, role: ?string, order: int, serviceId: string, extensions?: list<string>, actions: list<array{name: string, method: string, scope: string, label: string, icon: ?string, confirm: bool, role: ?string, style: string, extension?: ?string}>}> $metadata
     */
    public function __construct(
        array $metadata,
        private readonly ContainerInterface $admins,
        private readonly ManagerRegistry $doctrine,
        private readonly FieldGuesser $guesser,
        private readonly TranslatableAdapter $translations,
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
