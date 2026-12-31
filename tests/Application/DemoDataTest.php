<?php

namespace App\Tests\Application;

use App\Demo\DemoData;
use App\Entity\Admin;
use App\Entity\Expense;
use App\Entity\Invoice;
use App\Entity\Product;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Console\Tester\CommandTester;

/** suite:demo:load fills the demo company; --reset (which empties business data) only runs on a demo install. */
class DemoDataTest extends WebTestCase
{
    public function testLoadsTheDemoCompanyAndRefusesResetOutsideADemo(): void
    {
        $tester = new CommandTester((new Application(static::bootKernel()))->find('suite:demo:load'));

        $tester->execute(['--reset' => true], ['interactive' => false]);
        $this->assertSame(1, $tester->getStatusCode());
        $this->assertStringContainsString('SUITE_DEMO=1', $tester->getDisplay());

        $tester->execute([], ['interactive' => false]);
        $tester->assertCommandIsSuccessful();

        $em = static::getContainer()->get(EntityManagerInterface::class);
        $em->clear();
        $this->assertNotNull($em->getRepository(Admin::class)->findOneBy(['username' => DemoData::LOGIN]));
        $invoices = $em->getRepository(Invoice::class)->findAll();
        $this->assertCount(6, $invoices);
        $paid = array_filter($invoices, static fn (Invoice $i): bool => $i->isPaid());
        $this->assertCount(1, $paid, 'the first invoice is paid in full by its payment');
        $router = $em->getRepository(Product::class)->findOneBy(['name' => 'Routeur Wi-Fi pro']);
        $this->assertSame(3.0, (float) $router?->getStock());
        $this->assertTrue($router->isLowStock());
        $this->assertLessThan(new \DateTimeImmutable('-1 month'), $em->getRepository(Invoice::class)->findOneBy([], ['createdAt' => 'ASC'])?->getCreatedAt());
    }

    public function testResetThenReloadGivesTheSameData(): void
    {
        static::bootKernel();
        $demo = static::getContainer()->get(DemoData::class);
        $em = static::getContainer()->get(EntityManagerInterface::class);

        $first = $demo->load();
        $demo->reset();
        $this->assertSame(0, $em->getRepository(Invoice::class)->count([]));
        $this->assertSame(0, $em->getRepository(Expense::class)->count([]));

        $this->assertSame($first, $demo->load());
        $this->assertSame(7, $em->getRepository(Expense::class)->count([]));
    }

    public function testDemoInstallShowsTheBannerAndGuardsTheDemoLogin(): void
    {
        $_ENV['SUITE_DEMO'] = $_SERVER['SUITE_DEMO'] = '1';
        try {
            $browser = static::createClient();
            $demo = static::getContainer()->get(DemoData::class);
            $demo->load();
            $em = static::getContainer()->get(EntityManagerInterface::class);

            $browser->request('GET', '/en/login');
            $this->assertSelectorTextContains('.alert-info', 'password demo');
            $this->assertSelectorExists('.text-bg-warning a[href="/en/login"]');
            $this->assertResponseHeaderSame('X-Robots-Tag', 'noindex, nofollow', 'a demo never competes with the real site');

            $browser->loginUser($em->getRepository(Admin::class)->findOneBy(['username' => DemoData::LOGIN]));
            $browser->request('GET', '/admin/client');
            $this->assertResponseIsSuccessful();
            $browser->request('GET', '/admin/settings/migrations');
            $this->assertResponseStatusCodeSame(403);
            $browser->request('GET', '/admin/user');
            $this->assertResponseStatusCodeSame(403);
            foreach (['service', 'shop-item', 'automation'] as $admin) { // refused by the path, module installed or not
                $browser->request('POST', "/admin/$admin/new");
                $this->assertContains($browser->getResponse()->getStatusCode(), $admin === 'service' ? [403] : [403, 404]);
            }
        } finally {
            unset($_ENV['SUITE_DEMO'], $_SERVER['SUITE_DEMO']);
        }
    }
}
