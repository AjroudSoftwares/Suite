<?php

declare(strict_types=1);

namespace AjroudSoftwares\AdminBundle\Tests\Functional;

use AjroudSoftwares\AdminBundle\Search\SearchEngine;
use AjroudSoftwares\AdminBundle\Tests\App\DemoData;
use App\Entity\Guide;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\HttpClient\HttpClient;

/**
 * The site search with a real server, when MEILISEARCH_TEST_URL (and MEILISEARCH_TEST_KEY) name one. It writes only
 * indexes whose name starts with "admin_bundle_test_", and deletes them. SiteSearchTest covers the rest without a server.
 */
final class RealMeilisearchTest extends PublishingTestCase
{
    private int $lastTask = -1;

    protected function setUp(): void
    {
        if ((getenv('MEILISEARCH_TEST_URL') ?: '') === '') {
            $this->markTestSkipped('Set MEILISEARCH_TEST_URL to try a real Meilisearch.');
        }
        $this->browser = static::createClient(['environment' => 'test_publishing_real_search']);
        DemoData::load($this->em());
        $this->as('admin');
        $this->deleteIndexes();
        $this->lastTask = $this->tasks('limit=1')[0]['uid'] ?? -1;
    }

    protected function tearDown(): void
    {
        if ((getenv('MEILISEARCH_TEST_URL') ?: '') !== '') {
            $this->deleteIndexes();
        }
        parent::tearDown();
    }

    public function testWhatVisitorsFind(): void
    {
        $id = $this->id('Published guide');
        $this->save($id, [
            'body' => '<p>' . str_repeat('Filler words. ', 80) . '</p><p>Fish &amp; <b>chips</b> 1 &lt; 2.</p><p>' . str_repeat('More words. ', 80) . '</p>',
            'title__ar' => 'مُقَدِّمَةُ الكِتَابِ',
            'body__ar' => "<p>نَصٌّ عَنِ الإِسْلَامِ لِلْقُرَّاءِ\u{200F}</p>",
        ]);
        $this->press($id, 'submit', 'ar');
        $this->press($id, 'approve', 'ar');
        $this->press($id, 'publish', 'ar');
        $this->command('admin:search:index');

        $this->assertSame(['Published guide'], $this->found('en', 'PUBLISHED'));
        $this->assertSelectorTextSame('li mark', 'Published');
        $this->assertSame(['Published guide'], $this->found('en', 'publishd'), 'a typing mistake');
        $this->assertSame([], $this->found('en', 'draft'));
        $this->assertSame(['Published guide'], $this->found('en', 'chips'));
        $extract = $this->browser->getCrawler()->filter('li p')->html();
        $this->assertStringContainsString('Fish &amp; <mark>chips</mark> 1 &lt; 2', $extract);
        $this->assertLessThan(400, \strlen($extract), 'an extract, not the whole text');

        $this->assertCount(1, $this->found('ar', 'مقدمة'), 'without the vowels');
        $this->assertCount(1, $this->found('ar', 'الاسلام'), 'without the hamza');
        $this->assertCount(1, $this->found('ar', 'للقراء'), 'without the invisible mark a word processor left');
        $this->assertCount(1, $this->found('ar', "للقراء\u{200F}"), 'with it in the search');
        $this->assertSame([], $this->found('ar', 'Published'), 'each language has its texts');
    }

    public function testChangesReachTheServer(): void
    {
        $this->command('admin:search:index');
        $draft = $this->id('Draft guide');
        $this->press($draft, 'submit');
        $this->press($draft, 'approve');
        $this->press($draft, 'publish');
        $this->assertSame(['Draft guide'], $this->found('en', 'draft'));
        $this->em()->getRepository(Guide::class)->find($draft)?->setTitle('A <b>new</b> name');
        $this->em()->flush();
        $this->command('admin:search:sync');
        $this->assertSame(['A <b>new</b> name'], $this->found('en', 'new'));
        $this->assertStringContainsString('A &lt;b&gt;<mark>new</mark>&lt;/b&gt; name', (string) $this->browser->getResponse()->getContent());
        $this->press($draft, 'unpublish');
        $this->assertSame([], $this->found('en', 'new'));
        $this->assertSame(1, $this->documents('guide_en'), 'taken out of the engine, not only hidden');

        $this->browser->request('GET', '/admin/guide/' . $this->id('Published guide') . '/delete');
        $this->browser->submitForm('Delete');
        $this->settle();
        $this->assertSame(0, $this->documents('guide_en'));
    }

    public function testRecordsWithAnyIdentifier(): void
    {
        $engine = static::getContainer()->get(SearchEngine::class);
        \assert($engine instanceof SearchEngine);
        $engine->remove('other_en', ['1']); // nothing was indexed yet
        $engine->configure('other_en', ['title', 'text'], 'en');
        $engine->clear('other_en');
        $engine->put('other_en', ['018f-ab' => ['title' => 'Second', 'text' => 'apple'], 'a/b é' => ['title' => 'Apple', 'text' => 'first']]);
        $this->settle();
        $this->assertSame(['a/b é', '018f-ab'], array_keys($engine->find('other_en', 'apple', ['title', 'text'], 'en', 20, 0)->texts), 'the most important field first');
        $page = $engine->find('other_en', 'apple', ['title', 'text'], 'en', 1, 1);
        $this->assertSame(['018f-ab'], array_keys($page->texts));
        $this->assertSame(2, $page->total);
        $engine->remove('other_en', ['a/b é']);
        $this->settle();
        $this->assertSame(1, $this->documents('other_en'));
        $engine->configure('other_xx', ['title'], 'eo'); // a language the server does not know
        $this->settle();
    }

    /** @return list<string> */
    private function found(string $locale, string $text): array
    {
        $this->settle();
        $page = $this->browser->request('GET', "/$locale/search?q=" . urlencode($text));
        $this->assertResponseIsSuccessful();

        return $page->filter('li a')->extract(['_text']);
    }

    private function command(string $name): void
    {
        $command = new CommandTester(new Application(static::$kernel ?? self::fail())->find($name));
        $this->assertSame(0, $command->execute([]), $command->getDisplay());
    }

    /** Waits until the server has done its work, and checks that it accepted all of it. */
    private function settle(): void
    {
        for ($i = 0; $this->tasks('limit=1&statuses=enqueued,processing') !== []; ++$i) {
            $this->assertLessThan(200, $i, 'The server is still busy.');
            usleep(50_000);
        }
        foreach ($this->tasks('limit=20&statuses=failed') as $task) {
            $code = $task['error']['code'] ?? '';
            $this->assertTrue($task['uid'] <= $this->lastTask || $code === 'index_not_found', "A task failed: $code");
        }
    }

    /** @return list<array{uid: int, error?: array{code: string}|null}> */
    private function tasks(string $query): array
    {
        /** @var array{results: list<array{uid: int, error?: array{code: string}|null}>} $answer */
        $answer = $this->ask('GET', "/tasks?$query");

        return $answer['results'];
    }

    private function documents(string $index): int
    {
        $count = $this->ask('GET', "/indexes/admin_bundle_test_$index/stats")['numberOfDocuments'] ?? null;

        return \is_int($count) ? $count : -1;
    }

    private function deleteIndexes(): void
    {
        foreach (['guide_en', 'guide_fr', 'guide_ar', 'other_en', 'other_xx'] as $index) {
            $this->ask('DELETE', "/indexes/admin_bundle_test_$index");
        }
    }

    /** @return array<mixed> */
    private function ask(string $method, string $path): array
    {
        return HttpClient::create(['auth_bearer' => getenv('MEILISEARCH_TEST_KEY') ?: ''])->request($method, getenv('MEILISEARCH_TEST_URL') . $path)->toArray(false);
    }
}
