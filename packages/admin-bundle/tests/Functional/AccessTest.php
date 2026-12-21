<?php

declare(strict_types=1);

namespace AjroudSoftwares\AdminBundle\Tests\Functional;

use AjroudSoftwares\AdminBundle\Tests\App\DemoData;
use App\Entity\Article;
use App\Entity\Category;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/** ajroud_admin.access: the writer edits articles and sees categories, the reader only sees articles. */
final class AccessTest extends WebTestCase
{
    private KernelBrowser $browser;

    protected function setUp(): void
    {
        $this->browser = static::createClient();
        DemoData::load($this->em());
    }

    public function testEditLevel(): void
    {
        $this->as('writer');
        $id = $this->articleId();
        foreach (['/admin/article' => 200, "/admin/article/$id" => 200, "/admin/article/$id/edit" => 200, '/admin/article/new' => 200, "/admin/article/$id/delete" => 403,
            '/admin/category' => 200, '/admin/category/new' => 403] as $url => $status) {
            $this->browser->request('GET', $url);
            $this->assertResponseStatusCodeSame($status, $url);
        }
        $this->browser->request('GET', "/admin/article/action/publish?id=$id");
        $this->assertResponseIsSuccessful();
        $this->browser->request('POST', '/admin/article/action/delete-selected', ['ids' => [(string) $id]]);
        $this->assertResponseStatusCodeSame(403);
        $this->browser->request('GET', '/admin/');
        $this->assertResponseRedirects(); // no dashboard: the first admin this role opens
    }

    public function testViewLevel(): void
    {
        $this->as('reader');
        $id = $this->articleId();
        $crawler = $this->browser->request('GET', "/admin/article/$id");
        $this->assertResponseIsSuccessful();
        $this->assertCount(0, $crawler->filter('[formaction*="/action/"], a[href*="/action/"], a[href$="/edit"]'), 'nothing to change');
        foreach (["/admin/article/$id/edit", '/admin/article/new', "/admin/article/$id/delete", "/admin/article/action/publish?id=$id", '/admin/category'] as $url) {
            $this->browser->request('GET', $url);
            $this->assertResponseStatusCodeSame(403, $url);
        }
    }

    public function testAnImportCreatesNoRelatedRecordTheUserMayNotCreate(): void
    {
        $this->as('writer'); // edits articles, only sees categories
        $file = (string) tempnam(sys_get_temp_dir(), 'csv');
        file_put_contents($file, "Name;Cat\nBrand new;Nowhere\nKnown;Guides\n");
        $form = $this->browser->request('GET', '/admin/article/import')->selectButton('Read the file')->form();
        $form['file']->upload($file);
        $token = (string) $this->browser->submit($form)->filter('input[name="_token"]')->attr('value');
        unlink($file);
        $this->browser->request('POST', '/admin/article/import', ['_token' => $token, '_step' => 'import', 'settings' => [
            'fields' => ['title' => ['column' => 'Name'], 'category' => ['column' => 'Cat'], 'status' => ['column' => '__fixed', 'rules' => 'draft']], 'mode' => 'create', 'createMissing' => '1',
        ]]);
        $this->assertSame(0, $this->em()->getRepository(Category::class)->count(['name' => 'Nowhere']));
        $this->assertSame(0, $this->em()->getRepository(Article::class)->count(['title' => 'Brand new']), 'the line is rejected');
        $this->assertSame(1, $this->em()->getRepository(Article::class)->count(['title' => 'Known']));
    }

    private function as(string $user): void
    {
        $this->browser->setServerParameters(['PHP_AUTH_USER' => $user, 'PHP_AUTH_PW' => $user]);
    }

    private function articleId(): int
    {
        return (int) $this->em()->getRepository(Article::class)->findOneBy(['title' => 'Article 08'])?->getId();
    }

    private function em(): EntityManagerInterface
    {
        return static::getContainer()->get(EntityManagerInterface::class);
    }
}
