<?php

declare(strict_types=1);

namespace AjroudSoftwares\AdminBundle\Mcp;

use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Symfony\Component\HttpKernel\Exception\TooManyRequestsHttpException;
use Symfony\Component\RateLimiter\RateLimiterFactory;

/**
 * Refuses requests that are too many (ajroud_admin.mcp.rate_limit) or too large.
 *
 * @internal
 */
final readonly class RequestLimiter
{
    /** Registrations and token requests are small. */
    public const int SMALL = 65536;

    public function __construct(private ?RateLimiterFactory $limiter = null)
    {
    }

    /** @throws HttpException 413 or 429 */
    public function check(Request $request, int $maxBody = self::SMALL, ?string $key = null): void
    {
        if ((int) $request->headers->get('Content-Length', '0') > $maxBody || \strlen($request->getContent()) > $maxBody) {
            throw new HttpException(413, \sprintf('The request is larger than %d bytes.', $maxBody));
        }
        $limit = $this->limiter?->create($key ?? 'ip-' . $request->getClientIp())->consume();
        if ($limit !== null && !$limit->isAccepted()) {
            throw new TooManyRequestsHttpException(max(1, $limit->getRetryAfter()->getTimestamp() - time()), 'Too many requests: wait before trying again.');
        }
    }
}
