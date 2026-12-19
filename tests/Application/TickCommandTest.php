<?php

namespace App\Tests\Application;

use App\Event\TickEvent;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;

/** app:tick, the hourly clock modules listen to (TickEvent): it passes the time and prints their reports. */
class TickCommandTest extends KernelTestCase
{
    public function testDispatchesTheTime(): void
    {
        $kernel = static::bootKernel();
        $seen = null;
        static::getContainer()->get(EventDispatcherInterface::class)->addListener(TickEvent::class, static function (TickEvent $event) use (&$seen): void {
            $seen = $event->now;
            $event->report('Module X: 2 reminders sent');
        });

        $tester = new CommandTester((new Application($kernel))->find('app:tick'));
        $this->assertSame(0, $tester->execute(['--at' => '2026-12-31 08:00']));
        $this->assertSame('2026-12-31 08:00', $seen?->format('Y-m-d H:i'));
        $this->assertStringContainsString('Module X: 2 reminders sent', $tester->getDisplay());
    }
}
