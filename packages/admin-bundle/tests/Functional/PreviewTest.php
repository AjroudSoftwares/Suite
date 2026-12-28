<?php

declare(strict_types=1);

namespace AjroudSoftwares\AdminBundle\Tests\Functional;

use Symfony\Component\HttpFoundation\UriSigner;

/** Signed links to the page of a guide that is not published. */
final class PreviewTest extends PublishingTestCase
{
    public function testALinkShowsADraftToAnyoneWhoHasIt(): void
    {
        $id = $this->id('Draft guide');
        $this->save($id, ['title__ar' => 'دليل']);
        $crawler = $this->browser->click($this->browser->request('GET', "/admin/guide/$id")->selectLink('Preview')->link());
        $links = $crawler->filter('input[readonly]')->extract(['value']);
        $this->assertCount(2, $links, 'the languages that have a text');

        $this->browser->setServerParameters([]);
        $this->site("/en/guides/$id", 404);
        foreach ($links as $link) {
            $this->site($link, 200);
            $this->assertResponseHeaderSame('X-Robots-Tag', 'noindex, nofollow');
            $this->assertResponseHeaderSame('Referrer-Policy', 'no-referrer');
            $this->assertStringContainsString('no-store', (string) $this->browser->getResponse()->headers->get('Cache-Control'));
        }
        $this->site(str_replace('/en/', '/ar/', $links[0]), 404);
        $this->site(str_replace("/guides/$id", '/guides/' . $this->id('Guide in review'), $links[0]), 404);
        $this->site(str_replace('preview=1', 'preview=2', $links[0]), 404);
        $this->site("/en/guides/$id?preview=1", 404);
    }

    public function testALinkExpires(): void
    {
        $id = $this->id('Draft guide');
        $signer = static::getContainer()->get(UriSigner::class);
        \assert($signer instanceof UriSigner);
        $url = "http://localhost/en/guides/$id?preview=1";
        $this->site($signer->sign($url, new \DateTimeImmutable('+1 hour')), 200);
        $this->site($signer->sign($url, new \DateTimeImmutable('-1 second')), 404);
        $this->site($signer->sign("http://localhost/en/guides/$id"), 404);
    }

    public function testWhoGetsLinks(): void
    {
        $id = $this->id('Draft guide');
        $page = $this->browser->request('GET', "/admin/guide/$id/preview?days=30");
        $this->assertSame('30 day(s)', $page->filter('.btn-group .active')->text());
        $this->browser->request('GET', "/admin/guide/$id/preview?days=9999");
        $this->assertSelectorTextSame('.btn-group .active', '7 day(s)');
        $this->as('reader');
        $this->browser->request('GET', "/admin/guide/$id/preview");
        $this->assertResponseStatusCodeSame(403);
        $this->as('admin');
        $this->browser->request('GET', '/admin/article/1/preview');
        $this->assertResponseStatusCodeSame(404, 'no preview in this admin');
        $this->site("/en/guides/{$this->id('Published guide')}", 200);
        $this->assertResponseNotHasHeader('Referrer-Policy');
    }
}
