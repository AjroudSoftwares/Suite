<?php

declare(strict_types=1);

namespace AjroudSoftwares\AdminBundle\Tests\Unit;

use AjroudSoftwares\AdminBundle\AjroudAdminBundle;
use AjroudSoftwares\AdminBundle\Config\AdminSettings;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Config\Definition\Exception\InvalidConfigurationException;
use Symfony\Component\Config\Definition\Processor;
use Symfony\Component\DependencyInjection\ContainerBuilder;

final class AdminSettingsTest extends TestCase
{
    public function testDerivedValues(): void
    {
        $settings = new AdminSettings('Admin', 'ROLE_ADMIN', ['fr', 'ar'], 'admin', '#3b7540');

        $this->assertSame('fr', $settings->defaultLocale());
        $this->assertTrue($settings->supportsLocale('ar'));
        $this->assertFalse($settings->supportsLocale('en'));
        $this->assertTrue($settings->isRtl('ar'));
        $this->assertTrue($settings->isRtl('fa_IR'));
        $this->assertFalse($settings->isRtl('fr'));
        $this->assertSame('59, 117, 64', $settings->primaryRgb());
    }

    public function testDefaults(): void
    {
        $this->assertSame(
            ['title' => 'Admin', 'role' => 'ROLE_ADMIN', 'access' => [], 'locales' => ['en'], 'content_locales' => [], 'templates_dir' => 'admin', 'uploads_directory' => 'uploads', 'theme' => ['primary' => '#0d6efd'], 'publishing' => false, 'editing' => false, 'media' => false, 'sources' => false, 'comments' => false, 'two_factor' => false, 'search' => ['enabled' => false, 'url' => 'http://localhost:7700', 'key' => '', 'prefix' => '']],
            array_diff_key($this->process([]), ['mcp' => 0]),
        );
    }

    public function testTheMcpModuleIsOffAndSafeByDefault(): void
    {
        $mcp = $this->process([])['mcp'];
        $this->assertIsArray($mcp);
        $this->assertSame([false, true, 120, []], [$mcp['enabled'], $mcp['oauth_only'], $mcp['rate_limit'], $mcp['allowed_origins']]);
        $this->expectException(InvalidConfigurationException::class);
        $this->process(['mcp' => ['path' => 'https://example.com/mcp']]);
    }

    public function testThePrimaryColorMustBeAHexColor(): void
    {
        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionMessage('theme.primary must be a #rrggbb color');

        $this->process(['theme' => ['primary' => 'green']]);
    }

    /**
     * @param array<string, mixed> $config
     *
     * @return array<string, mixed>
     */
    private function process(array $config): array
    {
        $extension = (new AjroudAdminBundle())->getContainerExtension();
        $configuration = $extension?->getConfiguration([], new ContainerBuilder());
        $this->assertNotNull($configuration);

        return (new Processor())->processConfiguration($configuration, [$config]);
    }
}
