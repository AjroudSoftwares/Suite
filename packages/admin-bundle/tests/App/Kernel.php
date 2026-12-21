<?php

declare(strict_types=1);

namespace AjroudSoftwares\AdminBundle\Tests\App;

use AjroudSoftwares\AdminBundle\AjroudAdminBundle;
use Doctrine\Bundle\DoctrineBundle\DoctrineBundle;
use Gedmo\Translatable\Entity\Translation;
use Gedmo\Translatable\TranslatableListener;
use Psr\Log\NullLogger;
use Symfony\Bundle\FrameworkBundle\FrameworkBundle;
use Symfony\Bundle\FrameworkBundle\Kernel\MicroKernelTrait;
use Symfony\Bundle\SecurityBundle\SecurityBundle;
use Symfony\Bundle\TwigBundle\TwigBundle;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Kernel as BaseKernel;
use Symfony\Component\Routing\Loader\Configurator\RoutingConfigurator;
use Symfony\Component\Security\Core\User\PasswordAuthenticatedUserInterface;

/**
 * A minimal app using the bundle: the functional tests run against it, and `php -S` on tests/App/public previews it
 * (users admin/admin and editor/editor, HTTP basic auth; demo data from DemoData).
 *
 * Its code IS the documentation's examples: config, routes, templates, entities, admins and listeners all come from
 * docs/examples/, so an example that stops working fails the tests.
 */
final class Kernel extends BaseKernel
{
    use MicroKernelTrait;

    public const string EXAMPLES = __DIR__ . '/../../docs/examples';

    public function registerBundles(): iterable
    {
        yield new FrameworkBundle();
        yield new TwigBundle();
        yield new SecurityBundle();
        yield new DoctrineBundle();
        yield new AjroudAdminBundle();
    }

    public function getProjectDir(): string
    {
        return __DIR__;
    }

    public function getCacheDir(): string
    {
        return $this->varDir() . '/cache/' . $this->environment;
    }

    public function getLogDir(): string
    {
        return $this->varDir() . '/log';
    }

    /** One folder per checkout: two copies of the bundle must never share a compiled container. */
    private function varDir(): string
    {
        return sys_get_temp_dir() . '/ajroud-admin-bundle-' . substr(md5(__DIR__), 0, 8);
    }

    public function __invoke(): Response
    {
        return new Response('<h1>App page</h1>');
    }

    protected function configureContainer(ContainerConfigurator $container): void
    {
        $test = $this->environment === 'test';
        $container->extension('framework', [
            'secret' => 'test',
            'test' => $test,
            'session' => ['storage_factory_id' => $test ? 'session.storage.factory.mock_file' : 'session.storage.factory.native'],
            'csrf_protection' => true,
            'form' => true,
            'validation' => ['enable_attributes' => true],
            'asset_mapper' => ['importmap_path' => '%kernel.project_dir%/importmap.php'],
            'php_errors' => ['log' => true],
        ]);
        $container->extension('twig', ['default_path' => self::EXAMPLES . '/templates']);
        $container->extension('doctrine', [
            'dbal' => ['url' => 'sqlite:///%kernel.cache_dir%/app.db'],
            'orm' => ['mappings' => [
                'App' => ['type' => 'attribute', 'dir' => self::EXAMPLES . '/src/Entity', 'prefix' => 'App\Entity'],
                'GedmoTranslatable' => ['type' => 'attribute', 'dir' => \dirname((string) (new \ReflectionClass(Translation::class))->getFileName()), 'prefix' => 'Gedmo\Translatable\Entity'],
            ]],
        ]);
        // Gedmo Translatable, as StofDoctrineExtensionsBundle would register it: entity columns hold English.
        $listener = $container->services()->set(TranslatableListener::class)
            ->call('setDefaultLocale', ['en'])
            ->call('setTranslatableLocale', ['en']);
        foreach (['loadClassMetadata', 'postLoad', 'postPersist', 'preFlush', 'onFlush'] as $event) {
            $listener->tag('doctrine.event_listener', ['event' => $event]);
        }
        $container->extension('security', [
            'password_hashers' => [PasswordAuthenticatedUserInterface::class => 'plaintext'],
            'role_hierarchy' => ['ROLE_ADMIN' => ['ROLE_USER'], 'ROLE_WRITER' => ['ROLE_USER'], 'ROLE_READER' => ['ROLE_USER']],
            'providers' => ['users' => ['memory' => ['users' => [
                'admin' => ['password' => 'admin', 'roles' => ['ROLE_ADMIN']],
                'editor' => ['password' => 'editor', 'roles' => ['ROLE_USER']],
                'writer' => ['password' => 'writer', 'roles' => ['ROLE_WRITER']],
                'reader' => ['password' => 'reader', 'roles' => ['ROLE_READER']],
            ]]]],
            'firewalls' => ['main' => ['lazy' => true, 'provider' => 'users', 'http_basic' => null, 'logout' => ['path' => '/logout']]],
            'access_control' => [['path' => '^/admin', 'roles' => 'ROLE_USER']],
        ]);
        $container->import(self::EXAMPLES . '/config/packages/ajroud_admin.yaml');
        $container->extension('ajroud_admin', ['access' => [
            'ROLE_WRITER' => ['edit' => ['article'], 'view' => ['category']],
            'ROLE_READER' => ['view' => ['article']],
        ]]);

        // Every example class (admins, listeners) is a service, as in an app with the default services.yaml.
        $container->services()->defaults()->autowire()->autoconfigure()
            ->load('App\\', self::EXAMPLES . '/src/')->exclude(self::EXAMPLES . '/src/Entity');
        if ($test) {
            $container->services()->set('logger', NullLogger::class); // keep expected 401/403 out of the test output
        }
    }

    protected function configureRoutes(RoutingConfigurator $routes): void
    {
        $routes->import(self::EXAMPLES . '/config/routes/ajroud_admin.yaml');
        $routes->import(self::EXAMPLES . '/src/Controller/', 'attribute');
        $routes->add('app_admin_settings', '/admin/settings')->controller('kernel');
        $routes->add('logout', '/logout');
    }
}
