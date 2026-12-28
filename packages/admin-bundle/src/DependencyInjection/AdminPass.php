<?php

declare(strict_types=1);

namespace AjroudSoftwares\AdminBundle\DependencyInjection;

use AjroudSoftwares\AdminBundle\Attribute\AsAction;
use AjroudSoftwares\AdminBundle\Attribute\AsAdmin;
use AjroudSoftwares\AdminBundle\Attribute\AsAdminExtension;
use AjroudSoftwares\AdminBundle\Config\ActionScope;
use AjroudSoftwares\AdminBundle\Resource\Admin;
use AjroudSoftwares\AdminBundle\Resource\AdminExtension;
use AjroudSoftwares\AdminBundle\Resource\ResourceRegistry;
use Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface;
use Symfony\Component\DependencyInjection\Compiler\ServiceLocatorTagPass;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Exception\InvalidArgumentException;
use Symfony\Component\DependencyInjection\Reference;

/**
 * Collects the services tagged "ajroud_admin.admin" (classes with #[AsAdmin], autoconfigured) and stores their
 * metadata in the ResourceRegistry definition, with the extensions (#[AsAdminExtension], tag "ajroud_admin.admin_extension")
 * of each admin and their actions. Reflection happens here, at compile time only.
 *
 * @internal
 */
final class AdminPass implements CompilerPassInterface
{
    public const string TAG = 'ajroud_admin.admin';
    public const string EXTENSION_TAG = 'ajroud_admin.admin_extension';

    public function process(ContainerBuilder $container): void
    {
        if (!$container->hasDefinition(ResourceRegistry::class)) {
            return;
        }
        $metadata = [];
        $used = [];
        $services = [];
        $extensions = $this->extensions($container);
        foreach (array_keys($container->findTaggedServiceIds(self::TAG)) as $id) {
            $class = $container->getParameterBag()->resolveValue($container->getDefinition($id)->getClass() ?? $id);
            if (!\is_string($class) || !is_subclass_of($class, Admin::class)) {
                throw new InvalidArgumentException(\sprintf('Admin "%s" must extend %s.', $id, Admin::class));
            }
            $attribute = (new \ReflectionClass($class))->getAttributes(AsAdmin::class)[0] ?? null;
            if ($attribute === null) {
                throw new InvalidArgumentException(\sprintf('Admin "%s" needs the #[AsAdmin] attribute.', $class));
            }
            $as = $attribute->newInstance();
            $name = $as->name ?? self::kebab((new \ReflectionClass($as->entity))->getShortName());
            if (isset($metadata[$name])) {
                throw new InvalidArgumentException(\sprintf('Two admins are named "%s" (%s and %s): set a different name in #[AsAdmin].', $name, $metadata[$name]['serviceId'], $id));
            }
            $label = $as->label ?? ucfirst(str_replace('-', ' ', $name));
            $actions = self::actions($class, null);
            foreach ($extensions[$class] ?? [] as [$extensionId, $extensionClass]) {
                $actions = [...$actions, ...self::actions($extensionClass, $extensionId)];
                $services[$extensionId] = new Reference($extensionId);
            }
            $names = array_column($actions, 'name');
            if (\count($names) !== \count(array_unique($names))) {
                throw new InvalidArgumentException(\sprintf('Admin "%s" has two actions with the same name (%s): rename one of the methods.', $class, implode(', ', array_unique(array_diff_assoc($names, array_unique($names))))));
            }
            $used[$class] = $extensions[$class] ?? [];
            $metadata[$name] = [
                'name' => $name,
                'entity' => $as->entity,
                'label' => $label,
                'singular' => $as->singular ?? $label,
                'icon' => $as->icon,
                'group' => $as->group,
                'role' => $as->role,
                'order' => $as->order,
                'menu' => $as->menu,
                'serviceId' => $id,
                'actions' => $actions,
                'extensions' => array_column($used[$class], 0),
            ];
            $services[$id] = new Reference($id);
        }
        $unknown = array_diff_key($extensions, $used);
        if ($unknown !== []) {
            throw new InvalidArgumentException(\sprintf('Admin extension %s extends "%s", which is not an admin (no #[AsAdmin] service).', $extensions[array_key_first($unknown)][0][1], array_key_first($unknown)));
        }
        uasort($metadata, static fn (array $a, array $b): int => [$a['order'], $a['label']] <=> [$b['order'], $b['label']]);

        $container->getDefinition(ResourceRegistry::class)
            ->setArgument('$metadata', array_values($metadata))
            ->setArgument('$admins', ServiceLocatorTagPass::register($container, $services));
    }

    /**
     * Extension services by the admin class they extend, highest priority first.
     *
     * @return array<string, list<array{0: string, 1: class-string}>> [service id, class]
     */
    private function extensions(ContainerBuilder $container): array
    {
        $found = [];
        foreach (array_keys($container->findTaggedServiceIds(self::EXTENSION_TAG)) as $id) {
            $class = $container->getParameterBag()->resolveValue($container->getDefinition($id)->getClass() ?? $id);
            if (!\is_string($class) || !is_subclass_of($class, AdminExtension::class)) {
                throw new InvalidArgumentException(\sprintf('Admin extension "%s" must extend %s.', $id, AdminExtension::class));
            }
            $attribute = (new \ReflectionClass($class))->getAttributes(AsAdminExtension::class)[0] ?? null;
            if ($attribute === null) {
                throw new InvalidArgumentException(\sprintf('Admin extension "%s" needs the #[AsAdminExtension] attribute.', $class));
            }
            $as = $attribute->newInstance();
            $found[$as->admin][] = [$as->priority, $id, $class];
        }
        $sorted = [];
        foreach ($found as $admin => $list) {
            usort($list, static fn (array $a, array $b): int => $b[0] <=> $a[0]);
            $sorted[$admin] = array_map(static fn (array $e): array => [$e[1], $e[2]], $list);
        }

        return $sorted;
    }

    /**
     * The #[AsAction] methods of an admin class, checked here so that a wrong signature fails at compile time.
     *
     * $extension: service id of the extension declaring them, null for the admin's own actions.
     *
     * @param class-string $class
     *
     * @return list<array{name: string, method: string, scope: string, label: string, icon: ?string, confirm: bool, role: ?string, style: string, extension: ?string, readOnly: bool, domain: string}>
     */
    private static function actions(string $class, ?string $extension): array
    {
        $actions = [];
        foreach ((new \ReflectionClass($class))->getMethods(\ReflectionMethod::IS_PUBLIC) as $method) {
            $attribute = $method->getAttributes(AsAction::class)[0] ?? null;
            if ($attribute === null) {
                continue;
            }
            $as = $attribute->newInstance();
            $expected = $as->scope === ActionScope::Page ? 0 : 1;
            if ($method->isStatic() || $method->getNumberOfRequiredParameters() !== $expected) {
                throw new InvalidArgumentException(\sprintf('Action %s::%s() must take %s.', $class, $method->getName(), match ($as->scope) {
                    ActionScope::Row => 'the record as its only parameter',
                    ActionScope::Batch => 'the list of selected records as its only parameter',
                    ActionScope::Page => 'no parameter',
                }));
            }
            $name = self::kebab($method->getName());
            $actions[] = [
                'name' => $name,
                'method' => $method->getName(),
                'scope' => $as->scope->value,
                'label' => $as->label ?? ucfirst(str_replace('-', ' ', $name)),
                'icon' => $as->icon,
                'confirm' => $as->confirm,
                'role' => $as->role,
                'style' => $as->style,
                'extension' => $extension,
                'readOnly' => $as->readOnly,
                'domain' => $as->domain,
            ];
        }

        return $actions;
    }

    private static function kebab(string $name): string
    {
        return strtolower((string) preg_replace('/(?<!^)[A-Z]/', '-$0', $name));
    }
}
