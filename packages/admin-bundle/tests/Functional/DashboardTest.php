<?php

declare(strict_types=1);

namespace AjroudSoftwares\AdminBundle\Tests\Functional;

use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/** The layout, the menu and the language switch, through the demo app (tests/App). */
final class DashboardTest extends WebTestCase
{
    private function admin(): KernelBrowser
    {
        return static::createClient([], ['PHP_AUTH_USER' => 'admin', 'PHP_AUTH_PW' => 'admin']);
    }

    public function testAnonymousVisitorsMustLogIn(): void
    {
        static::createClient()->request('GET', '/admin/');

        $this->assertResponseStatusCodeSame(401);
    }

    public function testUsersWithoutTheAdminRoleAreRefused(): void
    {
        static::createClient([], ['PHP_AUTH_USER' => 'editor', 'PHP_AUTH_PW' => 'editor'])->request('GET', '/admin/');

        $this->assertResponseStatusCodeSame(403);
    }

    public function testLayoutAndMenu(): void
    {
        $crawler = $this->admin()->request('GET', '/admin/');

        $this->assertResponseIsSuccessful();
        $this->assertSelectorTextSame('h1', 'Dashboard');
        $this->assertSelectorTextSame('title', 'Dashboard · Acme');
        // docs/examples/templates/admin/layout.html.twig overrides the footer block.
        $this->assertSelectorTextContains('footer', 'Acme · Help');
        $this->assertSelectorExists('html[lang="en"][dir="ltr"]');
        $this->assertSelectorExists('link[href*="ajroud-admin/vendor/bootstrap/bootstrap.min"]');
        $this->assertStringContainsString('--admin-primary: #3b7540', $crawler->filter('style')->text());

        // Bundle entry, active on its own page.
        $this->assertSelectorTextSame('.admin-nav-link.active[aria-current="page"]', 'Dashboard');
        // Entries added by docs/examples/src/EventListener/AdminMenuListener.php.
        // Admins of group "Content", plus the page the listener adds to that section, then its "Links" section.
        $this->assertSame(['Content', 'Links'], $crawler->filter('.admin-nav-heading')->each(static fn ($h): string => trim($h->text())));
        $this->assertSame(['Articles', 'Categories', 'Statistics'], $crawler->filter('.admin-nav-section')->first()->filter('.admin-nav-link')->each(static fn ($a): string => trim($a->text())));
        $this->assertSelectorExists('.admin-nav-link[href="/admin/statistics"] svg');
        $this->assertSelectorExists('.admin-nav-link[href="https://example.com"][target="_blank"]');
        $this->assertSelectorNotExists('.admin-nav-link[href="/admin/settings"]', 'needs ROLE_SUPER_ADMIN');

        $this->assertSelectorExists('.admin-topbar a[href="/logout"]');
    }

    public function testCustomPageUsesTheAdminLayout(): void
    {
        $browser = $this->admin();
        \AjroudSoftwares\AdminBundle\Tests\App\DemoData::load(static::getContainer()->get('doctrine.orm.entity_manager'));
        $browser->request('GET', '/admin/statistics');

        $this->assertResponseIsSuccessful();
        $this->assertSelectorTextSame('h1', 'Statistics');
        $this->assertSelectorExists('.admin-sidebar .admin-nav-link.active[href="/admin/statistics"]');
        $this->assertSelectorTextSame('.admin-stat-value', '26', '25 articles and 1 archived');
    }

    public function testLanguageIsChosenFromTheMenuAndRemembered(): void
    {
        $browser = $this->admin();
        $crawler = $browser->request('GET', '/admin/');
        $browser->click($crawler->filter('a[hreflang="ar"]')->link());

        $this->assertSelectorExists('html[lang="ar"][dir="rtl"]');
        $this->assertSelectorExists('link[href*="bootstrap.rtl.min"]');
        $this->assertSelectorTextSame('h1', 'لوحة التحكم');

        $browser->request('GET', '/admin/');
        $this->assertSelectorExists('html[lang="ar"]', 'kept in the session');

        $browser->request('GET', '/admin/?_locale=xx');
        $this->assertSelectorExists('html[lang="ar"]', 'unsupported locales are ignored');
    }
}
