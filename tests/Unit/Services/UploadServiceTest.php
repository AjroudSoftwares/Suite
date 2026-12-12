<?php

namespace App\Tests\Unit\Services;

use App\Service\UploadService;
use App\Storage\Storages;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Asset\Packages;
use Symfony\Component\Asset\PathPackage;
use Symfony\Component\Asset\VersionStrategy\EmptyVersionStrategy;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

class UploadServiceTest extends TestCase
{
    private string $dir;
    private UploadService $uploads;

    protected function setUp(): void
    {
        $this->dir = sys_get_temp_dir() . '/upload-test-' . bin2hex(random_bytes(6));
        mkdir($this->dir . '/public/assets/media', 0o755, true);
        $packages = new Packages(new PathPackage('/', new EmptyVersionStrategy()));
        $this->uploads = new UploadService(new Storages($packages, $this->dir));
    }

    protected function tearDown(): void
    {
        (new Filesystem())->remove($this->dir);
    }

    public function testPrivateFilesRoundTrip(): void
    {
        $this->assertSame([], $this->uploads->listFiles());

        $this->uploads->uploadFiles([$this->upload('My Report.txt')]);

        $files = $this->uploads->listFiles();
        $this->assertCount(1, $files);
        $name = $files[0]['filename'];
        $this->assertStringEndsWith('_my_report.txt', $name);
        $this->assertSame('hello', stream_get_contents($this->uploads->readFile($name)));

        $this->uploads->deleteFile($name);
        $this->assertSame([], $this->uploads->listFiles());
    }

    #[DataProvider('badNames')]
    public function testOnlyPlainFileNames(string $name): void
    {
        $this->expectException(NotFoundHttpException::class);
        $this->uploads->readFile($name);
    }

    public static function badNames(): iterable
    {
        yield ['../.env'];
        yield ['..\\.env'];
        yield ['.env'];
        yield [''];
        yield ['missing.txt'];
    }

    public function testImagesAreDeletedOnlyInsideTheMediaFolder(): void
    {
        $path = $this->uploads->uploadImage($this->upload('photo.txt'));
        $this->assertStringStartsWith('assets/media/projects/', $path);
        $this->assertFileExists($this->dir . '/public/' . $path);

        file_put_contents($this->dir . '/public/index.php', '<?php');
        $this->uploads->deleteImage('assets/media/../../index.php');
        $this->assertFileExists($this->dir . '/public/index.php');

        // Older rows use Windows separators.
        $this->uploads->deleteImage(str_replace('/', '\\', $path));
        $this->assertFileDoesNotExist($this->dir . '/public/' . $path);
    }

    private function upload(string $name): UploadedFile
    {
        $file = tempnam(sys_get_temp_dir(), 'up');
        file_put_contents($file, 'hello');

        return new UploadedFile($file, $name, 'text/plain', null, true);
    }
}
