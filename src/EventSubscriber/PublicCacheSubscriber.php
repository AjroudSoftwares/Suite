<?php

declare(strict_types=1);

namespace App\EventSubscriber;

use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Event\ResponseEvent;
use Symfony\Component\HttpKernel\KernelEvents;

/**
 * Marks public pages as cacheable by shared caches (Symfony's HTTP cache, later Cloudflare). Browsers always
 * revalidate, so a visitor sees an update as soon as the shared cache has it.
 * If a page starts using the session, Symfony makes its response private again (and PublicCacheTest fails).
 * A module's public page opts in with the route default `_public_cache: true` (modules/README.md).
 */
final class PublicCacheSubscriber implements EventSubscriberInterface
{
    public const TTL = 600;

    /** Not main_feed_index: it depends on who is logged in, so one shared copy would be wrong. */
    private const ROUTES = [
        'main_index', 'main_services', 'main_service', 'main_contact', 'main_meeting',
        'main_aboutus', 'main_meteo_privacy', 'main_terms', 'main_insights', 'main_insights_feed', 'main_article',
    ];

    public static function getSubscribedEvents(): array
    {
        return [KernelEvents::RESPONSE => 'makePublic'];
    }

    public static function isPublicPage(Request $request): bool
    {
        return in_array($request->attributes->get('_route'), self::ROUTES, true) || $request->attributes->get('_public_cache') === true;
    }

    public function makePublic(ResponseEvent $event): void
    {
        $request = $event->getRequest();
        $response = $event->getResponse();
        if (
            !$event->isMainRequest()
            || !$request->isMethodCacheable()
            || $response->getStatusCode() !== Response::HTTP_OK
            || !self::isPublicPage($request)
            // Arbitrary query strings would let anyone fill the cache with copies of the same page.
            || $request->getQueryString() !== null
        ) {
            return;
        }
        $response->setPublic();
        $response->setMaxAge(0);
        $response->setSharedMaxAge(self::TTL);
        $response->setEtag(hash('xxh128', (string) $response->getContent()));
    }
}
