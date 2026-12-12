<?php

declare(strict_types=1);

namespace AjroudSoftwares\AdminBundle\Tests\Unit;

use AjroudSoftwares\AdminBundle\Config\AdminSettings;
use AjroudSoftwares\AdminBundle\Twig\IconRenderer;
use AjroudSoftwares\AdminBundle\Twig\TemplateResolver;
use PHPUnit\Framework\TestCase;
use Twig\Environment;
use Twig\Loader\ArrayLoader;

final class TemplatesAndIconsTest extends TestCase
{
    public function testTheAppOverrideWinsOverTheBundleDefault(): void
    {
        $twig = new Environment(new ArrayLoader([
            'backoffice/layout.html.twig' => 'app',
            '@AjroudAdmin/layout.html.twig' => 'bundle',
            '@AjroudAdmin/dashboard.html.twig' => 'bundle',
        ]));
        $resolver = new TemplateResolver($twig, new AdminSettings('Admin', 'ROLE_ADMIN', ['en'], 'backoffice', '#000000'));

        $this->assertSame('backoffice/layout.html.twig', $resolver->resolve('layout.html.twig'));
        $this->assertSame('@AjroudAdmin/dashboard.html.twig', $resolver->resolve('dashboard.html.twig'));
        $this->assertSame(['backoffice/dashboard.html.twig', '@AjroudAdmin/dashboard.html.twig'], $resolver->candidates('dashboard.html.twig'));

        $this->expectException(\LogicException::class);
        $resolver->resolve('missing.html.twig');
    }

    public function testIcons(): void
    {
        $icons = new IconRenderer([\dirname(__DIR__) . '/App/assets/icons', \dirname(__DIR__, 2) . '/icons']);

        $this->assertStringStartsWith('<svg class="admin-icon" aria-hidden="true"', $icons->render('bi:gear'), 'app icon');
        $this->assertStringStartsWith('<svg class="big" aria-label="Menu" role="img"', $icons->render('bi:list', ['class' => 'big', 'aria-label' => 'Menu']), 'bundle icon');
        $this->assertSame('', $icons->render('bi:does-not-exist'));

        $this->expectException(\InvalidArgumentException::class);
        $icons->render('gear');
    }
}
