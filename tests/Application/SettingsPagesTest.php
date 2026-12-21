<?php

namespace App\Tests\Application;

use App\Entity\Admin;
use App\Entity\Client;
use App\Entity\Notification;
use App\Entity\Service;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\File\UploadedFile;

/** The admin's own pages (logs, files, notifications, CSV), old URLs and the actions that email a client. */
class SettingsPagesTest extends WebTestCase
{
    private KernelBrowser $browser;
    private EntityManagerInterface $em;

    protected function setUp(): void
    {
        $this->browser = static::createClient();
        $this->browser->disableReboot();
        $this->em = static::getContainer()->get(EntityManagerInterface::class);
    }

    public function testPagesRequireLogin(): void
    {
        $this->browser->request('GET', '/admin/logs');

        $this->assertResponseRedirects();
        $this->assertStringContainsString('/login', (string) $this->browser->getResponse()->headers->get('Location'));
    }

    public function testLogViewerFiltersByExactLevelAndPageSize(): void
    {
        $this->logIn();
        $logDir = static::getContainer()->getParameter('kernel.logs_dir');
        // var/log is not in git and Symfony doesn't create it: it is missing on a fresh checkout.
        if (!is_dir($logDir)) {
            mkdir($logDir, 0777, true);
        }
        $file = $logDir . '/test-2099-01-01.log';
        $lines = '';
        foreach (range(0, 59) as $i) {
            $level = ['INFO', 'WARNING', 'ERROR', 'CRITICAL'][$i % 4];
            $lines .= sprintf("[2099-01-01T10:%02d:00.000000+00:00] app.%s: message %d [] []\n", $i, $level, $i);
        }
        file_put_contents($file, $lines);

        try {
            foreach (['INFO', 'WARNING', 'ERROR', 'CRITICAL'] as $level) {
                $crawler = $this->browser->request('GET', "/admin/logs?date=2099-01-01&level=$level&limit=10");
                $this->assertResponseIsSuccessful();
                $shown = $crawler->filter('tbody .badge')->each(fn ($n) => trim($n->text()));
                $this->assertCount(10, $shown, "10 rows per page for $level");
                $this->assertSame([$level], array_values(array_unique($shown)), "only $level rows when filtering by $level");
            }

            $crawler = $this->browser->request('GET', '/admin/logs?date=2099-01-01&limit=50');
            $this->assertCount(50, $crawler->filter('tbody tr'), 'all levels, 50 per page');
            $this->assertSame('50', $crawler->filter('#log-limit option[selected]')->attr('value'));
            $this->assertSelectorExists('nav a[href*="page=2"]');

            $crawler = $this->browser->request('GET', '/admin/logs?date=2099-01-01&limit=999');
            $this->assertCount(20, $crawler->filter('tbody tr'), 'unknown page size falls back to 20');
        } finally {
            unlink($file);
        }

        $this->browser->request('GET', '/admin/logs?date=../../etc/passwd&level=NOPE&page=-3');
        $this->assertResponseIsSuccessful('bad input is ignored');
        $this->assertSelectorTextSame('h1', 'Journaux');
    }

    public function testFileManagerFormsAreCsrfProtected(): void
    {
        $this->logIn();
        $crawler = $this->browser->request('GET', '/admin/settings/files');

        $this->assertResponseIsSuccessful();
        $this->assertCount(1, $crawler->filter('form[action="/admin/settings/uploadFiles"] input[name="_token"]'));
        $this->browser->request('POST', '/admin/settings/uploadFiles');
        $this->assertResponseStatusCodeSame(403);
    }

    public function testNotificationsAreReadOnceShownAndCanBeDeleted(): void
    {
        $this->em->persist(new Notification('Nouvelle demande', 'Jane', '/admin/contact'));
        $this->em->flush();
        $this->logIn();

        $crawler = $this->browser->request('GET', '/admin/');
        $this->assertSelectorTextContains('.admin-topbar summary .badge', '1');
        $this->assertSelectorTextContains('.admin-notifications', 'Nouvelle demande');

        $crawler = $this->browser->request('GET', '/admin/notifications');
        $this->assertResponseIsSuccessful();
        $this->assertSelectorExists('.list-group-item a[href="/admin/contact"]');
        $this->browser->request('GET', '/admin/');
        $this->assertSelectorNotExists('.admin-topbar summary .badge');

        $crawler = $this->browser->request('GET', '/admin/notifications');
        $this->browser->submit($crawler->filter('.list-group-item form')->form());
        $this->assertResponseRedirects('/admin/notifications');
        $this->assertSame([], $this->em->getRepository(Notification::class)->findAll());
    }

    public function testOldUrlsRedirect(): void
    {
        $this->logIn();
        foreach ([
            '/admin/dashboard' => '/admin/',
            '/admin/app/contact/list' => '/admin/contact',
            '/admin/app/quote/01ARZ3NDEKTSV4RRFFQ69G5FAV/edit' => '/admin/quote/01ARZ3NDEKTSV4RRFFQ69G5FAV/edit',
            '/admin/app/admin/create' => '/admin/user/new',
            '/admin/app/unknown/list' => '/admin/',
            '/backoffice/invoice' => '/admin/invoice',
        ] as $old => $new) {
            $this->browser->request('GET', $old);
            $this->assertResponseRedirects($new, 301, $old);
        }
    }

    public function testServicesCsvExportAndImport(): void
    {
        $this->logIn();
        $crawler = $this->browser->request('GET', '/admin/service');
        $this->assertSelectorExists('a[href="/admin/services-csv/export"]');
        $this->assertSelectorExists('a[href="/admin/services-csv/import"][data-admin-modal]');

        $this->browser->request('GET', '/admin/services-csv/export');
        $this->assertResponseIsSuccessful();
        $this->assertResponseHeaderSame('Content-Type', 'text/csv; charset=UTF-8');

        $service = $this->em->getRepository(Service::class)->findOneBy([]);
        $csv = tempnam(sys_get_temp_dir(), 'csv');
        file_put_contents($csv, $service->getId() . ",Titre CSV,<p>Desc</p>,CSV title,<p>Desc</p>,عنوان,<p>وصف</p>\n99999,x,x,x,x,x,x\n");
        $crawler = $this->browser->request('GET', '/admin/services-csv/import');
        $form = $crawler->selectButton('Importer un CSV')->form();
        $form['csv_file']->upload(new UploadedFile($csv, 'services.csv', 'text/csv', test: true));
        $this->browser->submit($form);
        $this->assertResponseRedirects('/admin/service');
        $this->browser->followRedirect();
        $this->assertSelectorTextContains('.admin-toasts', '1 mis à jour');
        $this->assertSelectorTextContains('.admin-toasts', '1 lignes ignorées');
        $this->em->clear();
        $this->assertSame('Titre CSV', $this->em->find(Service::class, $service->getId())->getTitle());
    }

    public function testBackupsPageWithoutOffsiteStorage(): void
    {
        $this->logIn();
        $this->browser->request('GET', '/admin/settings/backups');

        $this->assertResponseIsSuccessful();
        $this->assertSelectorExists('.admin-card'); // off-site status: modules/cloud/tests
        $this->assertSelectorExists('a[href="/admin/settings/backups"]'); // menu entry
        $this->assertSelectorNotExists('#broken-links');

        $this->em->getConnection()->executeStatement('PRAGMA defer_foreign_keys = ON'); // until the test's rollback: such a link can no longer be saved
        $this->em->getConnection()->executeStatement("INSERT INTO task (title, type, due_at, created_by_id, created_at, updated_at) VALUES ('Orphan', 'call', '2026-12-01 10:00:00', 999999, '2026-12-01 10:00:00', '2026-12-01 10:00:00')");
        $this->browser->request('GET', '/admin/settings/backups');
        $this->assertSelectorTextContains('#broken-links', 'task.created_by_id');

        $this->browser->request('POST', '/admin/settings/backups/run', ['_token' => 'wrong']);
        $this->assertResponseStatusCodeSame(403);
    }

    private function logIn(): void
    {
        $this->browser->loginUser($this->em->getRepository(Admin::class)->findOneBy(['username' => 'admin']));
    }
}
