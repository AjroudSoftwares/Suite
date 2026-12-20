<?php

namespace App\Tests\Unit;

use PHPUnit\Framework\TestCase;
use Symfony\Component\Process\Process;

/** config/demo_env.php: an App Service named *demo* runs without App Settings; an App Setting still wins. */
class DemoEnvTest extends TestCase
{
    public function testDemoDefaults(): void
    {
        $this->assertSame(['1', 'sqlite:////home/data/db.sqlite', 'smtp://mail.test', '0', 'website,licensing'], $this->env(['WEBSITE_SITE_NAME' => 'Ajroudsoftwares-DEMO', 'MAILER_DSN' => 'smtp://mail.test']));
        $this->assertSame([false, false, false, false, false], $this->env(['WEBSITE_SITE_NAME' => 'ajroudsoftwares']), 'production untouched');
        $this->assertSame([false, false, false, false, false], $this->env(['WEBSITE_SITE_NAME' => 'suite-demo', 'SUITE_DEMO' => '0']), 'opted out');
    }

    /** @param array<string, string> $env */
    private function env(array $env): mixed
    {
        $code = 'require "config/demo_env.php"; echo json_encode([getenv("SUITE_DEMO") === "0" ? false : getenv("SUITE_DEMO"), getenv("DATABASE_URL"), getenv("MAILER_DSN"), getenv("SUITE_LICENCE_CHECK"), getenv("SUITE_MODULES_OFF")]);';
        $process = new Process([\PHP_BINARY, '-r', $code], \dirname(__DIR__, 2), $env + ['SUITE_DEMO' => false, 'DATABASE_URL' => false, 'MAILER_DSN' => false, 'SUITE_LICENCE_CHECK' => false, 'SUITE_MODULES_OFF' => false, 'WEBSITE_SITE_NAME' => false]);
        $process->mustRun();

        return json_decode($process->getOutput(), true);
    }
}
