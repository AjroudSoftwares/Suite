<?php

declare(strict_types=1);

namespace AjroudSoftwares\AdminBundle\Tests\Functional;

use AjroudSoftwares\AdminBundle\Tests\App\DemoData;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/** The dashboard of docs/examples/src/Dashboard/AppDashboard.php: placeholders, then one request per widget. */
final class DashboardWidgetsTest extends WebTestCase
{
    private KernelBrowser $browser;

    protected function setUp(): void
    {
        $this->browser = static::createClient([], ['PHP_AUTH_USER' => 'admin', 'PHP_AUTH_PW' => 'admin']);
        DemoData::load(static::getContainer()->get('doctrine.orm.entity_manager'));
    }

    public function testPagePlacesTheWidgetsAndEachLoadsOnItsOwn(): void
    {
        $crawler = $this->browser->request('GET', '/admin/');
        $this->assertSame(
            ['/admin/widget/published', '/admin/widget/drafts', '/admin/widget/this_month', '/admin/widget/per_category', '/admin/widget/per_day', '/admin/widget/latest'],
            $crawler->filter('[data-admin-widget]')->each(static fn ($w): string => (string) $w->attr('data-admin-widget')),
        );
        $this->assertSelectorExists('.col-xl-8 [data-admin-widget="/admin/widget/per_day"]');

        $this->browser->request('GET', '/admin/widget/published');
        $this->assertSelectorTextSame('.admin-stat-value', '19', '25 articles, every 4th a draft');
        $this->assertSelectorExists('.admin-widget-title a[href="/admin/article"]');

        $this->browser->request('GET', '/admin/widget/per_category');
        $chart = $this->browser->getCrawler()->filter('canvas[data-admin-chart]');
        $this->assertSame('doughnut', $chart->attr('data-admin-chart-type'));
        $this->assertSame(['labels' => ['Guides', 'News', 'Releases'], 'series' => [['label' => 'Articles', 'data' => [9, 8, 8]]]], json_decode((string) $chart->attr('data-admin-chart'), true));
        $this->assertSelectorExists('table.visually-hidden', 'the figures as a table for screen readers');

        $this->browser->request('GET', '/admin/widget/latest');
        $this->assertCount(5, $this->browser->getCrawler()->filter('.admin-widget-list li'));

        $this->browser->request('GET', '/admin/widget/nope');
        $this->assertResponseStatusCodeSame(404);
    }

    public function testWidgetsNeedTheAdminRole(): void
    {
        $this->browser->setServerParameters(['PHP_AUTH_USER' => 'editor', 'PHP_AUTH_PW' => 'editor']);
        $this->browser->request('GET', '/admin/widget/published');
        $this->assertResponseStatusCodeSame(403);
    }
}
