<?php

declare(strict_types=1);

namespace App\Module;

use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\HttpKernel\Bundle\AbstractBundle;

/**
 * Base class of an Ajroud Suite module (docs/10-editions-plan.md §4): a Symfony bundle in modules/<name>/ (or, once
 * extracted, a Composer package) that the core never references. Conventions, so a module needs no config file:
 *
 *  - every class of src/ is a service (autowired, autoconfigured), except Entity/ and the module class;
 *  - src/Controller/ routes are loaded by ModuleRouteLoader;
 *  - templates/ is the "@<Name>" Twig namespace (PortalBundle: "@Portal"), translations/ is loaded;
 *  - src/Entity/ is mapped by Doctrine, migrations/ is a migrations folder (namespace <Module>\Migrations).
 *
 * Admin pages are #[AsAdmin] classes; buttons on core admins are #[AsAdminExtension] classes.
 */
abstract class AbstractModule extends AbstractBundle
{
    /** Short machine name, e.g. "portal". */
    abstract public function moduleName(): string;

    /** Translation key of the module's name, shown in Paramètres. */
    abstract public function label(): string;

    abstract public function edition(): Edition;

    /** @param array<mixed> $config */
    public function loadExtension(array $config, ContainerConfigurator $container, ContainerBuilder $builder): void
    {
        $src = $this->getPath() . '/src/';
        $container->services()->defaults()->autowire()->autoconfigure()
            ->load($this->namespace() . '\\', $src)
            ->exclude([$src . 'Entity/', $src . (new \ReflectionClass($this))->getShortName() . '.php']);
    }

    public function prependExtension(ContainerConfigurator $container, ContainerBuilder $builder): void
    {
        $name = $this->getName();
        if (is_dir($this->getPath() . '/src/Entity')) {
            $builder->prependExtensionConfig('doctrine', ['orm' => ['mappings' => [$name => [
                'type' => 'attribute',
                'is_bundle' => false,
                'dir' => $this->getPath() . '/src/Entity',
                'prefix' => $this->namespace() . '\\Entity',
                'alias' => $name,
            ]]]]);
        }
        if (is_dir($this->getPath() . '/migrations')) {
            $builder->prependExtensionConfig('doctrine_migrations', ['migrations_paths' => [$this->namespace() . '\\Migrations' => $this->getPath() . '/migrations']]);
        }
    }

    public function namespace(): string
    {
        return (new \ReflectionClass($this))->getNamespaceName();
    }
}
