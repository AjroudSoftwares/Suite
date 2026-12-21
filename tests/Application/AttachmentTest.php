<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Entity\Admin;
use App\Entity\Attachment;
use App\Entity\Client;
use App\Entity\Invoice;
use App\Storage\Storages;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\File\UploadedFile;

/** Files kept with a record: private, opened by administrators only, deleted with it. */
class AttachmentTest extends WebTestCase
{
    private const string PDF = "%PDF-1.4\n1 0 obj<<>>endobj\ntrailer<<>>\n%%EOF\n";

    private KernelBrowser $browser;
    private EntityManagerInterface $em;

    protected function setUp(): void
    {
        $this->browser = static::createClient();
        $this->em = static::getContainer()->get(EntityManagerInterface::class);
        $this->browser->loginUser($this->em->getRepository(Admin::class)->findOneBy(['username' => 'admin']));
    }

    public function testFilesAreKeptWithTheirRecord(): void
    {
        $this->em->persist($client = (new Client())->setUsername('Files Co')->setEmail('files@example.com'));
        $this->em->persist($invoice = (new Invoice())->setProspect($client));
        $this->em->flush();
        $page = '/admin/invoice/' . $invoice->getId()?->toBase32();

        $this->attach($page, ['Contrat été 50%.pdf' => self::PDF, 'page.html' => '<script>alert(1)</script>']);
        $this->assertResponseRedirects($page);
        $crawler = $this->browser->followRedirect();
        $this->assertStringContainsString('Contrat été 50%.pdf', $crawler->filter('#attachments')->text());
        [$pdf, $html] = $this->em->getRepository(Attachment::class)->findBy(['recordType' => 'invoice'], ['id' => 'ASC']);
        $this->assertSame('admin', $pdf->getCreatedBy()?->getUserIdentifier());
        $files = static::getContainer()->get(Storages::class)->files();
        $this->assertTrue($files->fileExists($pdf->getPath()));

        $this->browser->request('GET', '/admin/attachments/' . $pdf->getId());
        $this->assertResponseIsSuccessful();
        $this->assertResponseHeaderSame('Content-Type', 'application/pdf');
        $this->assertSame(self::PDF, $this->browser->getInternalResponse()->getContent());
        $this->browser->request('GET', '/admin/attachments/' . $html->getId());
        $this->assertResponseHeaderSame('Content-Type', 'application/octet-stream');
        $this->assertStringStartsWith('attachment;', (string) $this->browser->getResponse()->headers->get('Content-Disposition'), 'never run in the browser');

        $this->browser->request('GET', '/api/content/attachment', server: ['HTTP_AUTHORIZATION' => 'Bearer test-token-0123456789abcdef0123456789abcdef']);
        $this->assertResponseIsSuccessful();
        $this->assertStringContainsString('page.html', (string) $this->browser->getResponse()->getContent());
        $this->assertStringNotContainsString($pdf->getPath(), str_replace('\/', '/', (string) $this->browser->getResponse()->getContent()));

        // One deleted by hand, the other with its record.
        $crawler = $this->browser->request('GET', $page);
        $this->browser->submit($crawler->filter('form[action="/admin/attachments/' . $html->getId() . '/delete"]')->form());
        $this->assertResponseRedirects($page);
        $this->assertFalse($files->fileExists($html->getPath()));
        $this->em->clear();
        $this->em->remove($this->em->find(Invoice::class, $invoice->getId()));
        $this->em->flush();
        $this->assertSame(0, $this->em->getRepository(Attachment::class)->count(['recordType' => 'invoice']));
        $this->assertFalse($files->fileExists($pdf->getPath()));
    }

    public function testARefusedDeletionKeepsTheFiles(): void
    {
        $this->em->persist($client = (new Client())->setUsername('Kept Files')->setEmail('kept-files@example.com'));
        $this->em->persist((new Invoice())->setProspect($client));
        $this->em->flush();
        $page = '/admin/client/' . $client->getId();
        $this->attach($page, ['contract.pdf' => self::PDF]);

        $crawler = $this->browser->request('GET', $page . '/delete');
        $this->browser->submit($crawler->filter('form[method=post]')->last()->form());
        $attachment = $this->em->getRepository(Attachment::class)->findOneBy(['recordType' => 'client']);
        $this->assertNotNull($attachment);
        $files = static::getContainer()->get(Storages::class)->files();
        $this->assertTrue($files->fileExists($attachment->getPath()));
        $files->delete($attachment->getPath());
    }

    public function testOnlyAdministratorsAndOnlyExistingRecords(): void
    {
        $this->browser->request('POST', '/admin/attachments/invoice/1');
        $this->assertResponseStatusCodeSame(403, 'no CSRF token');
        $this->browser->getCookieJar()->clear();
        $this->browser->request('GET', '/admin/attachments/1');
        $this->assertResponseStatusCodeSame(302, 'sent to the login page');
    }

    /** @param array<string, string> $files name => content */
    private function attach(string $page, array $files): void
    {
        $crawler = $this->browser->request('GET', $page);
        $this->assertResponseIsSuccessful();
        $form = $crawler->filter('#attachments form[enctype]')->form();
        $uploads = [];
        foreach ($files as $name => $content) {
            file_put_contents($path = (string) tempnam(sys_get_temp_dir(), 'att'), $content);
            $uploads[] = new UploadedFile($path, $name, test: true);
        }
        $this->browser->request('POST', $form->getUri(), $form->getPhpValues(), ['files' => $uploads]);
    }
}
