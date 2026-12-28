<?php

declare(strict_types=1);

namespace AjroudSoftwares\AdminBundle\Tests\Functional;

use AjroudSoftwares\AdminBundle\Resource\ResourceRegistry;
use AjroudSoftwares\AdminBundle\Tests\App\DemoData;
use AjroudSoftwares\AdminBundle\Tests\App\HideDraftsFilter;
use AjroudSoftwares\AdminBundle\Upload\FileStorage;
use AjroudSoftwares\AdminBundle\Upload\RecordFiles;
use App\Entity\Article;
use Doctrine\DBAL\Platforms\AbstractMySQLPlatform;
use Doctrine\DBAL\Platforms\PostgreSQLPlatform;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\Persistence\ManagerRegistry;
use Psr\Log\AbstractLogger;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\PropertyAccess\PropertyAccess;

/** Uploaded files go away with their last record, and only then; a failed save leaves nothing behind. */
final class RecordFilesTest extends WebTestCase
{
    private const string PUBLIC = __DIR__ . '/../App/public/';
    // A real 1×1 PNG: the Image constraint reads the file.
    private const string PNG = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg==';

    private KernelBrowser $browser;
    /** @var list<string> */
    private array $created = [];

    protected function setUp(): void
    {
        $this->browser = static::createClient([], ['PHP_AUTH_USER' => 'admin', 'PHP_AUTH_PW' => 'admin']);
        DemoData::load($this->em());
    }

    protected function tearDown(): void
    {
        array_map(static fn (string $file) => is_file(self::PUBLIC . $file) && unlink(self::PUBLIC . $file), $this->created);
        parent::tearDown();
    }

    public function testDeletingARecordDeletesItsFile(): void
    {
        $file = $this->file();
        $id = $this->cover('Article 04', $file);
        $this->browser->submit($this->browser->request('GET', "/admin/article/$id/delete")->selectButton('Delete permanently')->form());
        $this->assertResponseRedirects('/admin/article');
        $this->assertFileDoesNotExist(self::PUBLIC . $file);
    }

    public function testDeleteSelectedKeepsAFileStillUsed(): void
    {
        $own = $this->file();
        $shared = $this->file();
        $ids = [(string) $this->cover('Article 04', $own), (string) $this->cover('Article 05', $shared)];
        $this->cover('Article 06', $shared);
        $this->deleteSelected($ids);
        $this->assertFileDoesNotExist(self::PUBLIC . $own);
        $this->assertFileExists(self::PUBLIC . $shared, 'Article 06 still uses it');

        $this->deleteSelected([(string) $this->article('Article 06')->getId()]);
        $this->assertFileDoesNotExist(self::PUBLIC . $shared, 'its last record is gone');
    }

    public function testReplacingKeepsAFileStillUsed(): void
    {
        $shared = $this->file();
        $id = $this->cover('Article 04', $shared);
        $this->cover('Article 05', $shared);
        $crawler = $this->browser->request('GET', "/admin/article/$id/edit");
        $this->browser->submit($crawler->selectButton('Save')->form(['entity[cover__remove]' => true]));
        $this->assertResponseRedirects('/admin/article');
        $this->assertFileExists(self::PUBLIC . $shared);
    }

    public function testUndoingAnImportDeletesTheFilesOfItsRecords(): void
    {
        $csv = (string) tempnam(sys_get_temp_dir(), 'csv');
        file_put_contents($csv, "Title\nImported\n");
        $form = $this->browser->request('GET', '/admin/article/import')->selectButton('Read the file')->form();
        $form['file']->upload($csv);
        $crawler = $this->browser->submit($form);
        unlink($csv);
        $this->browser->request('POST', '/admin/article/import', [
            '_token' => $crawler->filter('input[name="_token"]')->attr('value'), '_step' => 'import',
            'settings' => ['fields' => ['title' => ['column' => 'Title', 'rules' => '']], 'mode' => 'create'],
        ]);
        $this->assertResponseRedirects('/admin/article');
        $file = $this->file();
        $this->cover('Imported', $file);

        $this->browser->submit($this->browser->request('GET', '/admin/article/import')->filter('button[value="undo"]')->form());
        $this->assertNull($this->em()->getRepository(Article::class)->findOneBy(['title' => 'Imported']));
        $this->assertFileDoesNotExist(self::PUBLIC . $file);
    }

    public function testARefusedDeleteKeepsTheFile(): void
    {
        $file = $this->file();
        $id = $this->cover('Article 04', $file);
        $this->refuse('DELETE', $this->em()->getClassMetadata(Article::class)->getTableName(), '23503', 'FOREIGN KEY constraint failed');
        $this->browser->submit($this->browser->request('GET', "/admin/article/$id/delete")->selectButton('Delete permanently')->form());
        $this->assertNotNull($this->article('Article 04'));
        $this->assertFileExists(self::PUBLIC . $file);
    }

    /** A soft-deleted record, hidden by a Doctrine filter, can come back: its file stays. */
    public function testARecordHiddenByAFilterStillCounts(): void
    {
        $file = $this->file();
        $this->cover('Article 04', $file); // a draft
        $deleted = $this->cover('Article 05', $file);
        $em = $this->em();
        $em->getConfiguration()->addFilter('hide_drafts', HideDraftsFilter::class);
        $em->getFilters()->enable('hide_drafts');
        $em->remove($em->find(Article::class, $deleted) ?? throw new \LogicException());
        $files = static::getContainer()->get(RecordFiles::class);
        \assert($files instanceof RecordFiles);
        $files->flushDeletions($em);
        $this->assertFileExists(self::PUBLIC . $file);
        $this->assertTrue($em->getFilters()->isEnabled('hide_drafts'), 'the filter is back');
    }

    public function testAStorageErrorIsLoggedAndTheRecordIsDeleted(): void
    {
        $id = $this->cover('Article 04', 'uploads/article/broken.png');
        $storage = $this->createStub(FileStorage::class);
        $storage->method('delete')->willThrowException(new \RuntimeException('Storage is down'));
        $logger = new class extends AbstractLogger {
            /** @var list<string> */
            public array $lines = [];

            public function log(mixed $level, string|\Stringable $message, array $context = []): void
            {
                $this->lines[] = (\is_string($level) ? $level : '') . ': ' . (\is_string($context['file'] ?? null) ? $context['file'] : '') . ' ' . (\is_string($context['error'] ?? null) ? $context['error'] : '');
            }
        };
        $registry = static::getContainer()->get(ResourceRegistry::class);
        $doctrine = static::getContainer()->get(ManagerRegistry::class);
        \assert($registry instanceof ResourceRegistry && $doctrine instanceof ManagerRegistry);
        $em = $this->em();
        $em->remove($em->find(Article::class, $id) ?? throw new \LogicException());
        (new RecordFiles($registry, $doctrine, $storage, PropertyAccess::createPropertyAccessor(), $logger))->flushDeletions($em);

        $this->assertNull($em->getRepository(Article::class)->findOneBy(['title' => 'Article 04']));
        $this->assertSame(['error: uploads/article/broken.png Storage is down'], $logger->lines);
    }

    /** The database refuses this statement from now on. */
    private function refuse(string $statement, string $table, string $code, string $message): void
    {
        $connection = $this->em()->getConnection();
        $platform = $connection->getDatabasePlatform();
        foreach (match (true) {
            $platform instanceof PostgreSQLPlatform => [
                "CREATE OR REPLACE FUNCTION refuse() RETURNS trigger LANGUAGE plpgsql AS \$\$ BEGIN RAISE EXCEPTION '$message' USING ERRCODE = '$code'; END \$\$",
                "CREATE TRIGGER refuse BEFORE $statement ON $table FOR EACH ROW EXECUTE FUNCTION refuse()",
            ],
            $platform instanceof AbstractMySQLPlatform => ["CREATE TRIGGER refuse BEFORE $statement ON $table FOR EACH ROW SIGNAL SQLSTATE '23000' SET MESSAGE_TEXT = '$message', MYSQL_ERRNO = 1451"],
            default => ["CREATE TRIGGER refuse BEFORE $statement ON $table BEGIN SELECT RAISE(ABORT, '$message'); END"],
        } as $sql) {
            $connection->executeStatement($sql);
        }
    }

    /** The record, its translations and its files are saved together or not at all. */
    public function testAFailedTranslationSavesNothing(): void
    {
        $before = glob(self::PUBLIC . 'uploads/article/*') ?: [];
        $png = (string) tempnam(sys_get_temp_dir(), 'img');
        file_put_contents($png, base64_decode(self::PNG, true));
        $this->refuse('INSERT', 'ext_translations', '53100', 'disk full');

        $form = $this->browser->request('GET', '/admin/article/new')->selectButton('Save')->form(['entity[title]' => 'Half saved', 'entity[title__fr]' => 'À moitié']);
        $form['entity[cover]']->upload($png);
        $this->browser->submit($form);
        $this->assertResponseStatusCodeSame(500);
        $this->assertNull($this->em()->getRepository(Article::class)->findOneBy(['title' => 'Half saved']));
        $this->assertSame($before, glob(self::PUBLIC . 'uploads/article/*') ?: [], 'the uploaded file is removed');

        $id = $this->article('Article 04')->getId();
        $form = $this->browser->request('GET', "/admin/article/$id/edit")->selectButton('Save')->form(['entity[title]' => 'Changed', 'entity[title__fr]' => 'Changé']);
        $this->browser->submit($form);
        $this->assertResponseStatusCodeSame(500);
        $this->em()->clear();
        $this->assertSame('Article 04', $this->em()->find(Article::class, $id)?->getTitle());
    }

    /** @param list<string> $ids */
    private function deleteSelected(array $ids): void
    {
        $this->browser->request('POST', '/admin/article/action/delete-selected', ['ids' => $ids]);
        $this->browser->submit($this->browser->getCrawler()->selectButton('Delete selected')->form());
        $this->assertResponseRedirects('/admin/article');
    }

    /** Stores a file as an upload would. */
    private function file(): string
    {
        $name = 'uploads/article/test-' . bin2hex(random_bytes(4)) . '.png';
        if (!is_dir(self::PUBLIC . 'uploads/article')) {
            mkdir(self::PUBLIC . 'uploads/article', recursive: true);
        }
        file_put_contents(self::PUBLIC . $name, base64_decode(self::PNG, true));

        return $this->created[] = $name;
    }

    private function cover(string $title, string $file): int
    {
        $article = $this->article($title)->setCover($file);
        $this->em()->flush();

        return (int) $article->getId();
    }

    private function article(string $title): Article
    {
        return $this->em()->getRepository(Article::class)->findOneBy(['title' => $title]) ?? throw new \LogicException($title);
    }

    private function em(): EntityManagerInterface
    {
        $em = static::getContainer()->get(EntityManagerInterface::class);
        \assert($em instanceof EntityManagerInterface);

        return $em;
    }
}
