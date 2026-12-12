<?php

declare(strict_types=1);

namespace App\EventSubscriber;

use Doctrine\DBAL\Exception\TableNotFoundException;
use Psr\Log\LoggerInterface;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Event\ExceptionEvent;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\HttpKernel\KernelEvents;

/**
 * The data API always answers JSON, also on errors. A missing table (a migration not run yet on the server,
 * migrations are run by hand) is a 503 that says which, instead of a 500.
 */
final readonly class ApiExceptionSubscriber implements EventSubscriberInterface
{
    public function __construct(private LoggerInterface $logger)
    {
    }

    public static function getSubscribedEvents(): array
    {
        // After the security listener (priority 1), which turns access errors into HTTP 401/403 exceptions.
        return [KernelEvents::EXCEPTION => ['onException', -10]];
    }

    public function onException(ExceptionEvent $event): void
    {
        if (!str_starts_with($event->getRequest()->getPathInfo(), '/api/content')) {
            return;
        }
        $exception = $event->getThrowable();

        if ($exception instanceof TableNotFoundException) {
            preg_match('/no such table: (\w+)/', $exception->getMessage(), $match);
            $this->logger->warning('Data API: table missing, run its migration', ['table' => $match[1] ?? null]);
            $event->setResponse(new JsonResponse([
                'error' => sprintf('The table "%s" does not exist yet on this server: its migration has not been run (docs/02-deployment.md).', $match[1] ?? '?'),
            ], Response::HTTP_SERVICE_UNAVAILABLE));

            return;
        }

        if ($exception instanceof HttpExceptionInterface) {
            $event->setResponse(new JsonResponse(['error' => $exception->getMessage() ?: Response::$statusTexts[$exception->getStatusCode()] ?? 'Error'], $exception->getStatusCode(), $exception->getHeaders()));

            return;
        }

        // Anything else: logged by Symfony as usual; the client gets no internals.
        $event->setResponse(new JsonResponse(['error' => 'Internal error. See the server logs.'], Response::HTTP_INTERNAL_SERVER_ERROR));
    }
}
