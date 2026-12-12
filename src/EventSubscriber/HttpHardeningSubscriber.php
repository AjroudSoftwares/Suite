<?php

declare(strict_types=1);

namespace App\EventSubscriber;

use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\Event\ResponseEvent;
use Symfony\Component\HttpKernel\KernelEvents;

/**
 * Site-wide HTTP hardening, done in the app so it works whatever the nginx/Azure config is:
 * - 301 redirect from www.<host> to <host> (one canonical host for SEO)
 * - security headers on every response
 * - no PHP version disclosure
 */
final class HttpHardeningSubscriber implements EventSubscriberInterface
{
    private const HEADERS = [
        'X-Content-Type-Options' => 'nosniff',
        'X-Frame-Options' => 'SAMEORIGIN',
        'Referrer-Policy' => 'strict-origin-when-cross-origin',
        'Permissions-Policy' => 'camera=(), microphone=(), geolocation=(), payment=(), usb=()',
    ];

    public static function getSubscribedEvents(): array
    {
        return [
            // Before the router (32) and the firewall (8): redirect without doing any other work.
            KernelEvents::REQUEST => ['redirectWww', 256],
            KernelEvents::RESPONSE => ['addSecurityHeaders', -256],
        ];
    }

    public function redirectWww(RequestEvent $event): void
    {
        if (!$event->isMainRequest()) {
            return;
        }
        $request = $event->getRequest();
        $host = $request->getHost();
        if (!str_starts_with($host, 'www.')) {
            return;
        }

        $port = $request->getPort();
        $defaultPort = $request->isSecure() ? 443 : 80;
        $url = $request->getScheme() . '://' . substr($host, 4)
            . ($port && (int) $port !== $defaultPort ? ':' . $port : '')
            . $request->getRequestUri();

        $event->setResponse(new RedirectResponse($url, RedirectResponse::HTTP_MOVED_PERMANENTLY));
    }

    public function addSecurityHeaders(ResponseEvent $event): void
    {
        if (!$event->isMainRequest()) {
            return;
        }
        $headers = $event->getResponse()->headers;
        foreach (self::HEADERS as $name => $value) {
            if (!$headers->has($name)) {
                $headers->set($name, $value);
            }
        }
        // HSTS only over HTTPS (Azure terminates TLS; trusted_proxies makes isSecure() reliable).
        // No includeSubDomains/preload: other subdomains are not all guaranteed to be HTTPS.
        if ($event->getRequest()->isSecure() && !$headers->has('Strict-Transport-Security')) {
            $headers->set('Strict-Transport-Security', 'max-age=31536000');
        }
        // PHP adds X-Powered-By itself (expose_php); drop it before headers are sent.
        $headers->remove('X-Powered-By');
        if (\PHP_SAPI !== 'cli' && !headers_sent()) {
            header_remove('X-Powered-By');
        }
    }
}
