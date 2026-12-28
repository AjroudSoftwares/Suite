<?php

declare(strict_types=1);

namespace AjroudSoftwares\AdminBundle\Tests\Functional;

use AjroudSoftwares\AdminBundle\Tests\App\DemoData;
use App\Entity\Article;
use App\Entity\Category;
use Doctrine\ORM\EntityManagerInterface;
use Gedmo\Translatable\Entity\Translation;
use Gedmo\Translatable\Entity\Repository\TranslationRepository;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/** Arabic text is found with or without vowel marks, tatweel and hamza forms, and stays stored as written. */
final class ArabicSearchTest extends WebTestCase
{
    private const string TITLE = 'قِصَّةُ مُوسَى وَإِبْرَاهِيمَ';
    private const string SUMMARY = 'بِسْمِ ٱللَّهِ ٱلرَّحْمَٰنِ ٱلرَّحِيمِ ۝ آيَـــة';

    private KernelBrowser $browser;

    protected function setUp(): void
    {
        $this->browser = static::createClient([], ['PHP_AUTH_USER' => 'admin', 'PHP_AUTH_PW' => 'admin']);
        $em = $this->em();
        DemoData::load($em);
        $em->persist(new Article()->setTitle(self::TITLE)->setSummary(self::SUMMARY));
        $em->persist(new Article()->setTitle('Up 50% on snake_case!'));
        $em->persist(new Category()->setName('الفَلْسَفَةُ الإسلاميّة'));
        $translated = $em->getRepository(Article::class)->findOneBy(['title' => 'Article 03']);
        $repository = $em->getRepository(Translation::class);
        \assert($translated !== null && $repository instanceof TranslationRepository);
        $repository->translate($translated, 'title', 'ar', 'رِسَالَةٌ إِلَى أَحْمَد');
        $em->flush();
        $em->clear();
    }

    /** @return iterable<string, array{string, list<string>}> */
    public static function searches(): iterable
    {
        yield 'without marks' => ['موسى', [self::TITLE]];
        yield 'with marks' => ['مُوسَى', [self::TITLE]];
        yield 'alef maqsura written ya' => ['موسي', [self::TITLE]];
        yield 'alef without hamza' => ['ابراهيم', [self::TITLE]];
        yield 'searched with tatweel' => ['مـــوسى', [self::TITLE]];
        yield 'alef wasla and superscript alef' => ['الله الرحمن', [self::TITLE]];
        yield 'stored tatweel and madda' => ['اية', [self::TITLE]];
        yield 'a translation' => ['رسالة الى احمد', ['Article 03']];
        yield 'ta marbuta written ha' => ['قصه', [self::TITLE]];
        yield 'another word' => ['عيسى', []];
        yield 'percent sign' => ['50%', ['Up 50% on snake_case!']];
        yield 'percent is not a wildcard' => ['5%n', []];
        yield 'underscore' => ['snake_case', ['Up 50% on snake_case!']];
        yield 'underscore is not a wildcard' => ['Articl_', []];
        yield 'the escape character' => ['case!', ['Up 50% on snake_case!']];
    }

    /** @param list<string> $titles */
    #[DataProvider('searches')]
    public function testListSearch(string $search, array $titles): void
    {
        $this->assertSame($titles, $this->titles(['q' => $search]));
    }

    public function testFilter(): void
    {
        $this->assertSame([self::TITLE], $this->titles(['filter' => ['title' => 'موسي']]));
        $this->assertSame(['Article 03'], $this->titles(['filter' => ['title' => 'احمد']]), 'in a translation');
        $this->assertSame(['Article 03'], $this->titles(['q' => 'رسالة', 'filter' => ['title' => 'احمد']]), 'search and filter on the same field');
        $this->assertSame([], $this->titles(['filter' => ['title' => 'Articl_']]));
    }

    public function testAutocomplete(): void
    {
        $this->browser->request('GET', '/admin/category/autocomplete?' . http_build_query(['q' => 'الفلسفة الاسلامية']));
        $answer = json_decode((string) $this->browser->getResponse()->getContent(), true);
        \assert(\is_array($answer) && \is_array($answer['results']));
        $this->assertSame(['الفَلْسَفَةُ الإسلاميّة'], array_column($answer['results'], 'text'));
    }

    /** Only marks: nothing to search, so the whole list. */
    public function testOnlyMarks(): void
    {
        $this->assertCount(20, $this->titles(['q' => 'ـَ']));
    }

    public function testStoredTextIsUntouched(): void
    {
        $this->titles(['q' => 'موسي']);
        $article = $this->em()->getRepository(Article::class)->findOneBy(['title' => self::TITLE]);
        $this->assertSame(self::SUMMARY, $article?->getSummary());
    }

    /**
     * @param array<string, mixed> $query
     *
     * @return list<string>
     */
    private function titles(array $query): array
    {
        $crawler = $this->browser->request('GET', '/admin/article?' . http_build_query($query));
        $this->assertResponseIsSuccessful();

        return array_values($crawler->filter('tbody tr')->reduce(static fn ($row): bool => $row->filter('td')->count() > 2)->each(static fn ($row): string => trim($row->filter('td')->eq(2)->text())));
    }

    private function em(): EntityManagerInterface
    {
        $em = static::getContainer()->get(EntityManagerInterface::class);
        \assert($em instanceof EntityManagerInterface);

        return $em;
    }
}
