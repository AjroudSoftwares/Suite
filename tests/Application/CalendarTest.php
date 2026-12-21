<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Entity\Admin;
use App\Entity\Client;
use App\Entity\Deal;
use App\Entity\Invoice;
use App\Entity\Meeting;
use App\Entity\Task;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/** Admin → Calendar: one month of meetings, tasks, invoice due dates and deal closes, each for who may see it. */
class CalendarTest extends WebTestCase
{
    private KernelBrowser $browser;
    private EntityManagerInterface $em;

    protected function setUp(): void
    {
        $this->browser = static::createClient();
        $this->browser->disableReboot();
        $this->em = static::getContainer()->get(EntityManagerInterface::class);
        $day = new \DateTimeImmutable('first day of this month 10:00');
        $this->em->persist($client = (new Client())->setUsername('Olive Labs'));
        $this->em->persist((new Meeting())->setName('Amel')->setEmail('amel@example.com')->setConfirmDate(\DateTime::createFromImmutable($day->modify('+3 days'))));
        $this->em->persist((new Task())->setTitle('Send the plans')->setDueAt($day->modify('+5 days')));
        $this->em->persist((new Invoice())->setProspect($client)->setAmount(100)->setSentAt($day)->setDueDate(new \DateTime($day->modify('+20 days')->format('Y-m-d'))));
        $this->em->persist((new Invoice())->setProspect($client)->setAmount(100)->setSentAt($day)->setPaid(true)->setDueDate(new \DateTime($day->modify('+21 days')->format('Y-m-d'))));
        $this->em->persist((new Deal())->setTitle('Second site')->setExpectedClose($day->modify('+25 days')->setTime(0, 0)));
        $this->em->persist((new Deal())->setTitle('Next month')->setExpectedClose($day->modify('+40 days')->setTime(0, 0)));
        $this->em->flush();
    }

    public function testTheMonthShowsWhatIsDue(): void
    {
        $this->as('ROLE_ADMIN');
        $crawler = $this->browser->request('GET', '/admin/calendar?_locale=en');
        $this->assertResponseIsSuccessful();
        $table = $crawler->filter('table.calendar-month')->text();
        foreach (['Amel', 'Send the plans', 'Second site'] as $text) {
            $this->assertStringContainsString($text, $table);
        }
        $this->assertCount(1, $crawler->filter('table.calendar-month a[href*="/admin/invoice/"]'), 'the paid invoice is not due');
        $this->assertStringNotContainsString('Next month', $table);
        $this->assertStringContainsString('Next month', $this->browser->request('GET', '/admin/calendar?month=' . (new \DateTimeImmutable('first day of next month'))->format('Y-m'))->filter('table')->text());
        $this->assertStringContainsString('/admin/calendar', $crawler->filter('nav, aside')->html(), 'in the menu');
    }

    public function testEachKindOnlyForWhoMaySeeIt(): void
    {
        $this->as('ROLE_ACCOUNTANT');
        $table = $this->browser->request('GET', '/admin/calendar')->filter('table.calendar-month');
        $this->assertResponseIsSuccessful();
        $this->assertCount(1, $table->filter('a[href*="/admin/invoice/"]'));
        $this->assertStringNotContainsString('Second site', $table->text(), 'accountants do not see deals');

        $this->as('ROLE_PODCAST_USER', 'reader');
        $this->browser->request('GET', '/admin/calendar');
        $this->assertResponseStatusCodeSame(403);
    }

    private function as(string $role, string $name = 'staff'): void
    {
        $admin = $this->em->getRepository(Admin::class)->findOneBy(['username' => 'admin']);
        \assert($admin instanceof Admin);
        $this->em->persist($user = (new Admin())->setUsername($name)->setEmail($name . '@example.com')->setPassword((string) $admin->getPassword())->setRoles([$role]));
        $this->em->flush();
        $this->browser->loginUser($user);
    }
}
