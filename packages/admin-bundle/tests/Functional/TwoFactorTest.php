<?php

declare(strict_types=1);

namespace AjroudSoftwares\AdminBundle\Tests\Functional;

use AjroudSoftwares\AdminBundle\Tests\App\DemoData;
use AjroudSoftwares\AdminBundle\TwoFactor\Entity\Enrolment;
use AjroudSoftwares\AdminBundle\TwoFactor\Totp;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\DomCrawler\Crawler;

final class TwoFactorTest extends WebTestCase
{
    private const string PAGE = '/admin/two-factor';

    private KernelBrowser $browser;

    public function testSetUpThenLogInWithACode(): void
    {
        $this->start('test_publishing');
        $page = $this->browser->request('GET', '/admin/');
        $this->assertResponseIsSuccessful();
        $this->assertCount(1, $page->filter('.admin-topbar a[href="' . self::PAGE . '"]'));

        $secret = $this->secret();
        $this->send('000000');
        $this->assertResponseStatusCodeSame(422);
        $this->assertSame($secret, $this->secret(), 'A wrong code does not change the key being scanned.');
        $used = $this->code($secret, -1);
        $codes = $this->send($used)->filter('ul.font-monospace li')->extract(['_text']);
        $this->assertCount(8, $codes);
        $stored = $this->enrolment();
        $this->assertStringNotContainsString($secret, $stored->secret);
        $this->assertStringNotContainsString($codes[0], $stored->recovery);
        $this->browser->request('GET', '/admin/article');
        $this->assertResponseIsSuccessful('This session gave its code.');

        // Elsewhere, the password alone opens nothing.
        $this->newSession();
        $this->browser->request('GET', '/admin/article?page=1');
        $this->assertResponseRedirects(self::PAGE);
        $page = $this->browser->followRedirect();
        $this->assertResponseIsSuccessful();
        $this->assertCount(0, $page->filter('#admin-sidebar'));
        $this->browser->request('POST', '/admin/article/1/delete');
        $this->assertResponseRedirects(self::PAGE);
        $this->send($used);
        $this->assertResponseStatusCodeSame(422);
        $this->browser->request('GET', '/admin/article');
        $this->assertResponseRedirects(self::PAGE);
        $this->browser->request('GET', '/admin/article?page=1');
        $this->send($this->code($secret, 0));
        $this->assertResponseRedirects('/admin/article?page=1');
        $this->browser->followRedirect();
        $this->assertResponseIsSuccessful();
        // Without the password sent again: the login kept in the session is whole.
        $this->browser->setServerParameters([]);
        $this->browser->request('GET', '/admin/article');
        $this->assertResponseIsSuccessful();

        // A recovery code works once, however it is typed.
        $this->newSession();
        $this->send(strtolower(str_replace('-', ' ', $codes[0])));
        $this->assertResponseRedirects('/admin/');
        $this->newSession();
        $this->send($codes[0]);
        $this->assertResponseStatusCodeSame(422);
        $this->assertSame(7, $this->enrolment()->recoveryLeft());

        // Turning it off needs a code too.
        $this->send($codes[1]);
        $this->browser->request('GET', self::PAGE);
        $this->browser->submitForm('Turn off', ['code' => '000000']);
        $this->assertResponseStatusCodeSame(422);
        $this->browser->submitForm('Turn off', ['code' => $codes[2]]);
        $this->newSession();
        $this->browser->request('GET', '/admin/');
        $this->assertResponseIsSuccessful();
    }

    public function testFiveWrongCodesThenARest(): void
    {
        $this->start('test_publishing');
        $codes = $this->send($this->code($this->secret(), 0))->filter('ul.font-monospace li')->extract(['_text']);
        $this->newSession();
        for ($i = 0; $i < 5; ++$i) {
            $this->send('000000');
        }
        $this->assertSelectorTextContains('.alert-danger', '15 minutes');
        $this->send($codes[0]);
        $this->assertResponseStatusCodeSame(422);
        $this->em()->createQuery(\sprintf('UPDATE %s e SET e.lockedUntil = :past', Enrolment::class))->execute(['past' => new \DateTimeImmutable('-1 minute')]);
        $this->send($codes[0]);
        $this->assertResponseRedirects('/admin/');

        // The phone and the codes are lost.
        $this->newSession();
        $this->browser->request('GET', '/admin/');
        $this->assertResponseRedirects(self::PAGE);
        $command = new CommandTester(new Application(static::$kernel ?? self::fail())->find('admin:two-factor:reset'));
        $this->assertSame(1, $command->execute(['user' => 'nobody']));
        $this->assertSame(0, $command->execute(['user' => 'admin']));
        $this->browser->setServerParameters([]); // even for the login already waiting in the session
        $this->browser->request('GET', self::PAGE);
        $this->assertResponseRedirects();
        $this->browser->request('GET', '/admin/');
        $this->assertResponseIsSuccessful();
    }

    public function testRequiredForWhoOpensTheAdmin(): void
    {
        $this->start('test_required');
        $this->browser->request('GET', '/admin/article');
        $this->assertResponseRedirects(self::PAGE);
        $this->assertSelectorExists('.admin-qr svg', (string) $this->browser->followRedirect()->html());
        $page = $this->send($this->code($this->secret(), 0));
        $this->assertSame('/admin/article', $page->filter('.card a.btn-primary')->attr('href'));
        $this->browser->request('GET', '/admin/article');
        $this->assertResponseIsSuccessful();

        $this->newSession('editor'); // no role of the admin
        $this->browser->request('GET', '/admin/article');
        $this->assertResponseStatusCodeSame(403);
    }

    public function testWithoutItsTableTheLoginStillWorks(): void
    {
        $this->start('test_publishing');
        $this->em()->getConnection()->executeStatement('DROP TABLE admin_two_factor');
        $this->browser->request('GET', '/admin/');
        $this->assertResponseIsSuccessful();
    }

    private function start(string $environment): void
    {
        $this->browser = static::createClient(['environment' => $environment]);
        DemoData::load($this->em());
        $this->newSession();
    }

    private function newSession(string $user = 'admin'): void
    {
        $this->browser->getCookieJar()->clear();
        $this->browser->setServerParameters(['PHP_AUTH_USER' => $user, 'PHP_AUTH_PW' => $user]);
    }

    private function secret(): string
    {
        return str_replace(' ', '', $this->browser->request('GET', self::PAGE)->filter('ol code')->text());
    }

    private function code(string $secret, int $drift): string
    {
        $left = 30 - time() % 30;
        if ($drift < 0 && $left < 12) {
            sleep($left); // the code of the step before must not become too old on its way
        }

        return Totp::code($secret, Totp::step(time()) + $drift);
    }

    private function send(string $code): Crawler
    {
        $form = $this->browser->request('GET', self::PAGE)->filter('main form')->form();

        return $this->browser->submit($form, ['code' => $code]);
    }

    private function enrolment(): Enrolment
    {
        $this->em()->clear();

        return $this->em()->getRepository(Enrolment::class)->findAll()[0];
    }

    private function em(): EntityManagerInterface
    {
        $manager = static::getContainer()->get(EntityManagerInterface::class);
        \assert($manager instanceof EntityManagerInterface);

        return $manager;
    }
}
