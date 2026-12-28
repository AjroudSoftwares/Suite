<?php

declare(strict_types=1);

namespace AjroudSoftwares\AdminBundle\Tests\Functional;

use AjroudSoftwares\AdminBundle\Http\AdminResponse;
use AjroudSoftwares\AdminBundle\Tests\App\DemoData;
use App\Entity\Article;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/** ?back=… returns to a page of the admin after a save, a delete or an action, and never to another site. */
final class ReturnUrlTest extends WebTestCase
{
    private const string LIST = '/admin/article';

    private KernelBrowser $browser;
    private int $id;

    protected function setUp(): void
    {
        $this->browser = static::createClient([], ['PHP_AUTH_USER' => 'admin', 'PHP_AUTH_PW' => 'admin']);
        $em = static::getContainer()->get(EntityManagerInterface::class);
        \assert($em instanceof EntityManagerInterface);
        DemoData::load($em);
        $this->id = (int) $em->getRepository(Article::class)->findOneBy(['title' => 'Article 04'])?->getId();
    }

    /** @return iterable<string, array{string, string}> the back value and where the admin must go */
    public static function backs(): iterable
    {
        yield 'a page with a query' => ['/admin/category/1?page=2&filter[a]=b', '/admin/category/1?page=2&filter[a]=b'];
        yield 'an anchor' => ['/admin/category/1#notes', '/admin/category/1#notes'];
        yield 'backslash' => ['/\\evil.example/x', self::LIST];
        yield 'later backslash' => ['/admin\\..\\\\evil.example', self::LIST];
        yield 'double slash' => ['//evil.example', self::LIST];
        yield 'another site' => ['https://evil.example', self::LIST];
        yield 'script' => ['javascript:alert(1)', self::LIST];
        yield 'tab' => ["/\t/evil.example", self::LIST];
        yield 'newline' => ["/\n/evil.example", self::LIST];
        yield 'trailing newline' => ["/admin/category/1\n", self::LIST];
        yield 'empty' => ['', self::LIST];
    }

    #[DataProvider('backs')]
    public function testDelete(string $back, string $expected): void
    {
        $crawler = $this->browser->request('GET', "/admin/article/$this->id/delete");
        $token = $crawler->filter('input[name="_token"]')->attr('value');
        $this->browser->request('POST', "/admin/article/$this->id/delete?" . http_build_query(['back' => $back]), ['_token' => $token]);
        $this->assertResponseRedirects($expected);
    }

    #[DataProvider('backs')]
    public function testSaveInADialog(string $back, string $expected): void
    {
        $form = $this->browser->request('GET', "/admin/article/$this->id/edit")->selectButton('Save')->form();
        $this->browser->request('POST', "/admin/article/$this->id/edit?" . http_build_query(['back' => $back]), $form->getPhpValues(), [], ['HTTP_X_ADMIN_MODAL' => '1']);
        $this->assertResponseStatusCodeSame(204);
        $this->assertSame($expected, $this->browser->getResponse()->headers->get(AdminResponse::MODAL_DONE_HEADER));
    }

    #[DataProvider('backs')]
    public function testAction(string $back, string $expected): void
    {
        $this->browser->request('POST', '/admin/article/action/archive', ['ids' => [(string) $this->id], 'back' => $back]);
        $form = $this->browser->getCrawler()->filter('form:has(input[name="_confirmed"])')->form();
        $this->assertSame($expected, $form->get('back')->getValue());
        $this->browser->request('POST', '/admin/article/action/archive', ['back' => $back] + $form->getPhpValues());
        $this->assertResponseRedirects($expected);
    }

    public function testAListInsteadOfAnAddress(): void
    {
        $crawler = $this->browser->request('GET', "/admin/article/$this->id/delete");
        $this->browser->request('POST', "/admin/article/$this->id/delete?back[]=/x", ['_token' => $crawler->filter('input[name="_token"]')->attr('value')]);
        $this->assertResponseRedirects(self::LIST);
    }
}
