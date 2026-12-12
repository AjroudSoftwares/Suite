<?php

namespace App\Tests\Application;

use App\Entity\Admin;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\Yaml\Yaml;

/** suite:install on the test database (tables already there): first admin and company profile, no questions. */
class InstallCommandTest extends KernelTestCase
{
    private string $file;

    protected function setUp(): void
    {
        $this->file = 'var/test-company-' . bin2hex(random_bytes(4)) . '.yaml';
    }

    protected function tearDown(): void
    {
        @unlink(static::getContainer()->getParameter('kernel.project_dir') . '/' . $this->file);
        parent::tearDown();
    }

    public function testInstallsWithoutQuestions(): void
    {
        $tester = new CommandTester((new Application(static::bootKernel()))->find('suite:install'));
        $tester->execute([
            '--admin' => 'owner',
            '--admin-email' => 'owner@example.com',
            '--admin-password' => 'a long enough password',
            '--company' => 'Example Co',
            '--website' => 'https://example.com/',
            '--company-file' => $this->file,
        ], ['interactive' => false]);

        $tester->assertCommandIsSuccessful();
        $this->assertStringContainsString('Tables already there', $tester->getDisplay());
        $admin = static::getContainer()->get(EntityManagerInterface::class)->getRepository(Admin::class)->findOneBy(['username' => 'owner']);
        $this->assertNotNull($admin);
        $this->assertContains('ROLE_ADMIN', $admin->getRoles());

        $company = Yaml::parseFile(static::getContainer()->getParameter('kernel.project_dir') . '/' . $this->file);
        $this->assertSame('Example Co', $company['parameters']['app.company']['name']);
        $this->assertSame('https://example.com', $company['parameters']['app.company']['website']);
        $this->assertSame('%app.company%', $company['twig']['globals']['company']);
    }

    public function testRefusesAShortPassword(): void
    {
        $tester = new CommandTester((new Application(static::bootKernel()))->find('suite:install'));
        $tester->execute(['--admin' => 'someone', '--admin-password' => 'short', '--company-file' => $this->file], ['interactive' => false]);

        $this->assertSame(1, $tester->getStatusCode());
        $this->assertStringContainsString('12 characters', $tester->getDisplay());
    }
}
