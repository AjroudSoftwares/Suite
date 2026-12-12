<?php

namespace App\Tests\Unit\Deploy;

use App\Deploy\RemovedFiles;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Filesystem\Filesystem;

class RemovedFilesTest extends TestCase
{
    public function testDeletesListedCodeOnly(): void
    {
        $dir = sys_get_temp_dir() . '/removed-' . bin2hex(random_bytes(6));
        $fs = new Filesystem();
        $files = ['src/Old.php', 'src/Kept.php', 'storage/private.txt', 'public/assets/media/photo.png', 'var/data/db.sqlite', '.env'];
        foreach ($files as $file) {
            $fs->dumpFile("$dir/$file", 'x');
        }
        $this->assertSame([], RemovedFiles::delete($dir), 'no list, nothing to do');

        $fs->dumpFile("$dir/" . RemovedFiles::LIST, implode("\n", [
            'src/Old.php', 'src/Missing.php', 'src/../.env', 'storage/private.txt', 'public/assets/media/photo.png', 'var/data/db.sqlite', '/etc/passwd', '',
        ]));
        $this->assertSame([], RemovedFiles::delete($dir));

        $left = array_values(array_filter($files, static fn($file) => is_file("$dir/$file")));
        $fs->remove($dir);
        $this->assertSame(array_values(array_diff($files, ['src/Old.php'])), $left);
    }
}
