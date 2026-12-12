<?php

namespace App\Tests\Application;

use App\Entity\Service;
use App\Service\ServiceCsv;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

class ServiceCsvTest extends KernelTestCase
{
    private string $file;

    protected function setUp(): void
    {
        $this->file = tempnam(sys_get_temp_dir(), 'csv');
    }

    protected function tearDown(): void
    {
        unlink($this->file);
        parent::tearDown();
    }

    public function testRoundTrip(): void
    {
        $csv = static::getContainer()->get(ServiceCsv::class);
        $service = static::getContainer()->get(EntityManagerInterface::class)->getRepository(Service::class)->findOneBy([]);
        $id = $service->getId();
        file_put_contents($this->file, "\xEF\xBB\xBF$id.0,Titre,\"<p>Texte, \"\"cité\"\" \\\"\" fin</p>\",Title,<p>Text</p>,عنوان,<p>نص</p>\n"
            . "\n,Nouveau,,New,,,\n99999,x,x,x,x,x,x\nabc,x,x,x,x,x,x\n");

        $this->assertSame(['created' => 1, 'updated' => 1, 'skipped' => 2], $csv->import($this->file));

        $before = $this->export($csv);
        $this->assertStringContainsString('عنوان', $before);
        $this->assertStringContainsString('Nouveau', $before);

        file_put_contents($this->file, $before);
        $this->assertSame(0, $csv->import($this->file)['created'], 'an export can be imported again');
        $this->assertSame($before, $this->export($csv), 'and changes nothing');
    }

    private function export(ServiceCsv $csv): string
    {
        $stream = fopen('php://memory', 'w+b');
        $csv->export($stream);
        rewind($stream);

        return (string) stream_get_contents($stream);
    }
}
