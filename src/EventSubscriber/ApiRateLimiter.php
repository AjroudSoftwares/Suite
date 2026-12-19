<?php

declare(strict_types=1);

namespace App\EventSubscriber;

use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\Event\ResponseEvent;
use Symfony\Component\HttpKernel\KernelEvents;
use Symfony\Component\RateLimiter\RateLimit;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;

/**
 * Rate limits on the data API, the MCP server and OAuth (/api/*, /oauth/*): per bearer token (hashed, never stored
 * in clear), per IP address for requests without one. Runs before the firewall, so failed logins count too. Over the
 * limit: 429 with Retry-After; every answer carries X-RateLimit-Limit and X-RateLimit-Remaining. Sub-requests (MCP
 * tools) are not counted again. Limits in config/packages/rate_limiter.yaml (env API_RATE_LIMIT*, 0 = off).
 */
final readonly class ApiRateLimiter implements EventSubscriberInterface
{
    private const string PATHS = '#^/(api|oauth)/#';
    private const string ATTRIBUTE = '_api_rate_limit';

    public function __construct(
        #[Autowire(service: 'limiter.api_token')] private RateLimiterFactoryInterface $tokens,
        #[Autowire(service: 'limiter.api_anonymous')] private RateLimiterFactoryInterface $anonymous,
        #[Autowire(env: 'int:API_RATE_LIMIT')] private int $tokenLimit,
        #[Autowire(env: 'int:API_RATE_LIMIT_ANONYMOUS')] private int $anonymousLimit,
    ) {
    }

    public static function getSubscribedEvents(): array
    {
        return [KernelEvents::REQUEST => ['onRequest', 16], KernelEvents::RESPONSE => 'onResponse']; // the firewall is 8
    }

    public function onRequest(RequestEvent $event): void
    {
        $request = $event->getRequest();
        if (!$event->isMainRequest() || !preg_match(self::PATHS, $request->getPathInfo())) {
            return;
        }
        $authorization = (string) $request->headers->get('Authorization');
        $token = preg_match('/^Bearer\s+(\S+)$/i', $authorization, $m) ? $m[1] : null;
        [$factory, $limit, $key] = $token !== null
            ? [$this->tokens, $this->tokenLimit, 'token-' . hash('sha256', $token)]
            : [$this->anonymous, $this->anonymousLimit, 'ip-' . $request->getClientIp()];
        if ($limit <= 0) {
            return;
        }
        $rate = $factory->create($key)->consume();
        $request->attributes->set(self::ATTRIBUTE, $rate);
        if (!$rate->isAccepted()) {
            $retry = max(1, $rate->getRetryAfter()->getTimestamp() - time());
            $response = new JsonResponse(['error' => 'Too many requests: try again in ' . $retry . ' seconds.'], JsonResponse::HTTP_TOO_MANY_REQUESTS, ['Retry-After' => (string) $retry]);
            $event->setResponse($response);
        }
    }

    public function onResponse(ResponseEvent $event): void
    {
        $rate = $event->getRequest()->attributes->get(self::ATTRIBUTE);
        if ($event->isMainRequest() && $rate instanceof RateLimit) {
            $event->getResponse()->headers->add(['X-RateLimit-Limit' => (string) $rate->getLimit(), 'X-RateLimit-Remaining' => (string) $rate->getRemainingTokens()]);
        }
    }
}
