<?php

namespace App\Tests\Application;

use App\Entity\Admin;
use App\Licence\Licence;
use App\Licence\LicenceStatus;
use App\Licence\LicenceVerifier;
use App\Module\Modules;
use App\Tests\Unit\Licence\TestLicences;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/** Paramètres → Licence and the top-bar warning. Runs with and without modules (SUITE_CORE_ONLY). */
class LicencePageTest extends WebTestCase
{
    public function testPageShowsEditionAndModules(): void
    {
        $browser = static::createClient();
        $browser->loginUser(static::getContainer()->get(EntityManagerInterface::class)->getRepository(Admin::class)->findOneBy(['username' => 'admin']));
        $modules = static::getContainer()->get(Modules::class);
        $browser->request('GET', '/admin/settings/licence');

        $this->assertResponseIsSuccessful();
        $this->assertSelectorTextContains('.admin-card', $modules->all() === [] ? 'Community' : 'Enterprise');
        foreach (array_keys($modules->all()) as $name) {
            $this->assertSelectorTextContains('table', $name);
        }
        // No SUITE_LICENCE in tests: Enterprise modules are flagged, the top bar warns.
        if ($modules->all() !== []) {
            $this->assertSelectorExists('.alert-warning');
            $this->assertSelectorExists('a.admin-icon-btn[href="/admin/settings/licence"]');
        } else {
            $this->assertSelectorNotExists('a.admin-icon-btn[href="/admin/settings/licence"]');
        }
    }

    /** "^0.32.0", what Composer writes by itself, never lets 0.33.0 in: buyers would stay on old modules. */
    public function testTheInstallCommandKeepsModulesUpToDate(): void
    {
        $browser = static::createClient();
        $container = static::getContainer();
        $browser->loginUser($container->get(EntityManagerInterface::class)->getRepository(Admin::class)->findOneBy(['username' => 'admin']));
        $key = TestLicences::key(new Licence('t1', 'ACME', ['portal'], new \DateTimeImmutable('+1 year')));
        $container->set(LicenceStatus::class, new LicenceStatus($container->get(LicenceVerifier::class), $container->get(Modules::class), $key, sys_get_temp_dir()));

        $browser->request('GET', '/admin/settings/licence');
        $this->assertSelectorTextContains('pre', "composer require 'ajroud-suite/portal:*'");
    }

    public function testAValidLicenceCoversItsModules(): void
    {
        $container = static::getContainer();
        $key = TestLicences::key(new Licence('t1', 'ACME', ['*'], new \DateTimeImmutable('+1 year')));
        $status = new LicenceStatus($container->get(LicenceVerifier::class), $container->get(Modules::class), $key, sys_get_temp_dir());

        $this->assertSame('ACME', $status->licence()?->customer);
        $this->assertSame([], $status->unlicensedModules());
        $this->assertFalse($status->needsAttention());

        $expired = TestLicences::key(new Licence('t2', 'ACME', ['*'], new \DateTimeImmutable('-1 day')));
        $status = new LicenceStatus($container->get(LicenceVerifier::class), $container->get(Modules::class), $expired, sys_get_temp_dir());
        $this->assertSame(array_keys($container->get(Modules::class)->all()), $status->unlicensedModules(), 'an expired licence covers nothing');
    }
}
