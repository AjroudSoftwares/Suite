<?php

declare(strict_types=1);

namespace App\EventSubscriber;

use App\Licence\LicenceCheckIn;
use Psr\Log\LoggerInterface;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpKernel\Event\TerminateEvent;
use Symfony\Component\HttpKernel\KernelEvents;

/**
 * Runs the daily licence check-in (LicenceCheckIn) after an admin page has been sent: no cron job needed on any
 * hosting, no delay for the visitor, and never on public pages.
 */
final readonly class LicenceCheckSubscriber
{
    public function __construct(private LicenceCheckIn $checkIn, private LoggerInterface $logger)
    {
    }

    #[AsEventListener(KernelEvents::TERMINATE)]
    public function onTerminate(TerminateEvent $event): void
    {
        $request = $event->getRequest();
        if (!$event->isMainRequest() || $request->getMethod() !== 'GET' || !str_starts_with($request->getPathInfo(), '/admin')
            || $event->getResponse()->getStatusCode() !== 200 || !$this->checkIn->isDue()) {
            return;
        }
        $saved = $this->checkIn->run();
        if (isset($saved['error'])) {
            $this->logger->notice('Licence check-in failed: {error}', ['error' => $saved['error']]);
        }
    }
}
