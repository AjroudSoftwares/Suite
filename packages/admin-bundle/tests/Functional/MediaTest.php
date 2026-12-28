<?php

declare(strict_types=1);

namespace AjroudSoftwares\AdminBundle\Tests\Functional;

use AjroudSoftwares\AdminBundle\Media\Entity\Media;
use AjroudSoftwares\AdminBundle\Media\MediaLibrary;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Component\Console\Tester\CommandTester;

/** The media library: uploads go in, any image field can take an image from it, and it is kept until deleted there. */
final class MediaTest extends PublishingTestCase
{
    private const string PUBLIC = __DIR__ . '/../App/public/';
    private const string PNG = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg==';

    /** @var list<string> files before their folder */
    private array $temporary = [];

    protected function tearDown(): void
    {
        foreach ($this->em()->getRepository(Media::class)->findAll() as $media) {
            @unlink(self::PUBLIC . $media->file);
        }
        foreach ($this->temporary as $path) {
            is_dir($path) ? @rmdir($path) : @unlink($path);
        }
        parent::tearDown();
    }

    public function testUploadChooseDescribeAndDelete(): void
    {
        // An upload in a form goes into the library.
        $draft = $this->id('Draft guide');
        $form = $this->browser->request('GET', "/admin/guide/$draft/edit")->selectButton('Save')->form();
        $form['entity[cover]']->upload($this->png('old map.png'));
        $this->browser->submit($form);
        $this->assertResponseRedirects();
        $media = $this->media()[0];
        $this->assertSame(['old map.png', $this->guide($draft)->getCover(), 'writer'], [$media->name, $media->file, $media->username]);

        // Another record takes it.
        $review = $this->id('Guide in review');
        $this->browser->request('GET', '/admin/media-library/pick?q=MAP');
        $this->assertSelectorExists('button[data-media-pick="' . $media->getId() . '"]');
        $this->save($review, ['cover__media' => (string) $media->getId()]);
        $this->assertSame($media->file, $this->guide($review)->getCover());
        $prefix = $this->prefix($this->browser->request('GET', "/admin/guide/$review/edit"));
        $this->browser->submitForm('Save', [$prefix . '[cover__media]' => '999']);
        $this->assertResponseStatusCodeSame(422);

        // Its texts, on the site too.
        $edit = '/admin/media-library/' . $media->getId();
        $page = $this->browser->request('GET', $edit);
        $this->assertSame(['Draft guide', 'Guide in review'], $page->filter('ul a[href^="/admin/guide/"]')->extract(['_text']));
        $this->assertSelectorNotExists('button[name="delete"]', 'still used');
        $this->browser->submitForm('Save', ['media[alts][en]' => 'A map', 'media[alts][ar]' => 'خَرِيطة', 'media[credit]' => 'National library', 'media[licence]' => 'CC0']);
        $this->assertResponseRedirects('/admin/media-library');
        $this->browser->request('GET', '/admin/media-library?q=' . urlencode('خريطه'));
        $this->assertSelectorCount(1, '.admin-media-grid li');
        $this->browser->request('GET', '/admin/media-library?undescribed=1');
        $this->assertSelectorNotExists('.admin-media-grid');
        $this->as('reviewer');
        $this->save($this->id('Published guide'), ['cover__media' => (string) $media->getId()]);
        $this->browser->request('GET', '/en/guides/' . $this->id('Published guide'));
        $this->assertSelectorExists('img[alt="A map"]');
        $this->assertSelectorTextSame('figcaption', 'National library (CC0)');

        // Deleting the records keeps the image; the library deletes it.
        foreach ([$draft, $review, $this->id('Published guide')] as $id) {
            $this->em()->remove($this->guide($id));
            $this->em()->flush();
        }
        $this->em()->getConnection()->executeStatement('DELETE FROM admin_revision');
        $this->assertFileExists(self::PUBLIC . $media->file);
        $this->browser->request('GET', $edit);
        $this->browser->submitForm('Delete');
        $this->assertSame([], $this->media());
        $this->assertFileDoesNotExist(self::PUBLIC . $media->file);
    }

    public function testUploadPageAndRights(): void
    {
        $form = $this->browser->request('GET', '/admin/media-library')->selectButton('Upload')->form();
        $text = sys_get_temp_dir() . '/admin-media-' . bin2hex(random_bytes(4)) . '.png';
        file_put_contents($text, 'not an image');
        $this->temporary[] = $text;
        $values = $form->getPhpValues();
        $file = static fn (string $path): array => ['name' => basename($path), 'type' => 'image/png', 'tmp_name' => $path, 'error' => \UPLOAD_ERR_OK, 'size' => filesize($path)];
        $this->browser->request('POST', '/admin/media-library', $values, ['files' => [$file($this->png('a.png')), $file($text)]]);
        $this->assertResponseStatusCodeSame(422);
        $this->assertSelectorTextContains('[role="alert"]', basename($text));
        $this->assertSame(['a.png'], array_map(static fn (Media $media): string => $media->name, $this->media()), 'the good one is kept');
        $this->browser->request('POST', '/admin/media-library', [], []);
        $this->assertResponseStatusCodeSame(403, 'no token');

        $this->as('reader');
        foreach (['', '/pick', '/' . $this->media()[0]->getId()] as $page) {
            $this->browser->request('GET', '/admin/media-library' . $page);
            $this->assertResponseStatusCodeSame(403, $page);
        }
    }

    public function testIndexingAndOwnCode(): void
    {
        $guide = $this->guide($this->id('Draft guide'));
        $guide->setCover('uploads/guide/older.png');
        $this->em()->flush();
        $tester = new CommandTester((new Application(static::$kernel ?? throw new \LogicException()))->find('admin:media:index'));
        $tester->execute([]);
        $this->assertStringContainsString('1 images', $tester->getDisplay());
        $tester->execute([]);
        $this->assertStringContainsString('0 images', $tester->getDisplay());
        $library = static::getContainer()->get(MediaLibrary::class);
        $this->assertSame('older.png', $library->of('uploads/guide/older.png')?->name);
        $this->assertSame($library->of('uploads/guide/older.png'), $library->add('uploads/guide/older.png', 'other'));
        $this->assertNull($library->of(null));
    }

    private function png(string $name): string
    {
        $folder = sys_get_temp_dir() . '/admin-media-' . bin2hex(random_bytes(4));
        mkdir($folder);
        array_push($this->temporary, "$folder/$name", $folder);
        file_put_contents("$folder/$name", base64_decode(self::PNG, true));

        return "$folder/$name";
    }

    /** @return list<Media> */
    private function media(): array
    {
        $this->em()->clear();

        return $this->em()->getRepository(Media::class)->findAll();
    }
}
