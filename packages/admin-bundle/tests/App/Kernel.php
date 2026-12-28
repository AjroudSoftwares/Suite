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
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Kernel as BaseKernel;
use Symfony\Component\Routing\Loader\Configurator\RoutingConfigurator;
use Symfony\Component\Security\Core\User\PasswordAuthenticatedUserInterface;
use Symfony\Component\Yaml\Yaml;

/**
 * A minimal app using the bundle: the functional tests run against it, and `php -S` on tests/App/public previews it
 * (users admin/admin and editor/editor, HTTP basic auth; demo data from DemoData).
 *
 * Its code IS the documentation's examples: config, routes, templates, entities, admins and listeners all come from
 * docs/examples/, so an example that stops working fails the tests.
 *
 * Environments "test" and "dev" leave the MCP module off, as it is by default; "test_mcp" and "mcp" turn it on.
 * "required" in the name asks everyone for the two-factor login.
 * "publishing" in the name turns the publishing module and its example (guides) on: "test_publishing", "publishing_mcp".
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

    /** One folder per checkout, and per TEST_TOKEN when parts of the suite run side by side: each has its own database. */
    private function varDir(): string
    {
        return sys_get_temp_dir() . '/ajroud-admin-bundle-' . substr(md5(__DIR__), 0, 8) . getenv('TEST_TOKEN');
    }

    public function __invoke(): Response
    {
        return new Response('<h1>App page</h1>');
    }

    protected function configureContainer(ContainerConfigurator $container): void
    {
        $test = str_starts_with($this->environment, 'test');
        $container->extension('framework', [
            'secret' => 'test',
            'test' => $test,
            'session' => ['storage_factory_id' => $test ? 'session.storage.factory.mock_file' : 'session.storage.factory.native'],
            'csrf_protection' => true,
            'form' => true,
            'validation' => ['enable_attributes' => true],
            'asset_mapper' => ['importmap_path' => '%kernel.project_dir%/importmap.php', 'server' => true],
            'php_errors' => ['log' => true],
        ]);
        $container->extension('twig', ['default_path' => self::EXAMPLES . '/templates']);
        $container->extension('doctrine', [
            'dbal' => ['url' => getenv('ADMIN_TEST_DATABASE_URL') ?: 'sqlite:///%kernel.cache_dir%/app.db'],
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
            'role_hierarchy' => ['ROLE_ADMIN' => ['ROLE_USER'], 'ROLE_WRITER' => ['ROLE_USER'], 'ROLE_READER' => ['ROLE_USER'], 'ROLE_REVIEWER' => ['ROLE_USER']],
            'providers' => ['users' => ['memory' => ['users' => [
                'admin' => ['password' => 'admin', 'roles' => ['ROLE_ADMIN']],
                'editor' => ['password' => 'editor', 'roles' => ['ROLE_USER']],
                'writer' => ['password' => 'writer', 'roles' => ['ROLE_WRITER']],
                'reviewer' => ['password' => 'reviewer', 'roles' => ['ROLE_REVIEWER']],
                'reader' => ['password' => 'reader', 'roles' => ['ROLE_READER']],
            ]]]],
            'firewalls' => $this->mcpFirewall() + ['main' => ['lazy' => true, 'provider' => 'users', 'http_basic' => null, 'logout' => ['path' => '/logout']]],
            'access_control' => [['path' => '^/admin', 'roles' => 'ROLE_USER']],
        ]);
        $container->import(self::EXAMPLES . '/config/packages/ajroud_admin.yaml');
        $container->extension('ajroud_admin', ['access' => [
            'ROLE_WRITER' => ['edit' => ['article'], 'view' => ['category']],
            'ROLE_READER' => ['view' => ['article']],
        ]]);

        if ($this->hasPublishing()) {
            $container->parameters()->set('env(MEILISEARCH_URL)', 'http://localhost:7700')->set('env(MEILISEARCH_KEY)', 'test-key');
            $container->import(self::EXAMPLES . '/config/packages/ajroud_admin_publishing.yaml');
        }
        if (str_contains($this->environment, 'required')) {
            $container->extension('ajroud_admin', ['two_factor' => 'required']);
        }
        if ($this->hasMcp()) {
            $container->import(self::EXAMPLES . '/config/packages/ajroud_admin_mcp.yaml');
        }
        if (str_ends_with($this->environment, 'real_search')) { // RealMeilisearchTest
            $container->extension('ajroud_admin', ['search' => ['url' => '%env(MEILISEARCH_TEST_URL)%', 'key' => '%env(MEILISEARCH_TEST_KEY)%', 'prefix' => 'admin_bundle_test_']]);
        } elseif ($test && $this->hasPublishing()) {
            $container->services()->set('ajroud_admin.search.http_client', MockHttpClient::class)->args([[FakeMeilisearch::class, 'answer']]);
        }
        if ($test && $this->hasMcp()) {
            $container->extension('ajroud_admin', ['mcp' => ['rate_limit' => 0]]); // RequestLimiterTest covers it
            $container->services()->set('ajroud_admin.mcp.http_client', MockHttpClient::class)->args([[FakeSites::class, 'answer']]);
        }

        // Every example class (admins, listeners) is a service, as in an app with the default services.yaml.
        $container->services()->defaults()->autowire()->autoconfigure()
            ->load('App\\', self::EXAMPLES . '/src/')->exclude([self::EXAMPLES . '/src/Entity', ...($this->hasPublishing() ? [] : [self::EXAMPLES . '/src/Admin/GuideAdmin.php', self::EXAMPLES . '/src/Admin/GuideCommentAdmin.php', self::EXAMPLES . '/src/Controller/GuideController.php'])]);
        if ($test) {
            $container->services()->set('logger', NullLogger::class); // keep expected 401/403 out of the test output
        }
    }

    private function hasPublishing(): bool
    {
        return str_contains($this->environment, 'publishing');
    }

    private function hasMcp(): bool
    {
        return str_ends_with($this->environment, 'mcp');
    }

    /** @return array<string, mixed> */
    private function mcpFirewall(): array
    {
        return $this->hasMcp() ? Yaml::parseFile(self::EXAMPLES . '/config/packages/security_mcp.yaml')['security']['firewalls'] : [];
    }

    protected function configureRoutes(RoutingConfigurator $routes): void
    {
        $routes->import(self::EXAMPLES . '/config/routes/ajroud_admin.yaml');
        $routes->import(self::EXAMPLES . '/config/routes/ajroud_admin_mcp.yaml');
        $routes->import(self::EXAMPLES . '/src/Controller/', 'attribute');
        $routes->add('app_admin_settings', '/admin/settings')->controller('kernel');
        $routes->add('logout', '/logout');
    }
}
