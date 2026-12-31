<?php

declare(strict_types=1);

namespace App\Demo;

use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\Event\ResponseEvent;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\KernelEvents;

/**
 * The public demo (SUITE_DEMO=1) hands out an admin login: visitors try the business admins and AI agents, but cannot
 * lock others out or deface the site. The demo login cannot open settings (except AI agents), logs, users or
 * licences, nor change website content, nor upload attachments (anyone could host files there); nobody changes website content through the data API (agents included, MCP
 * calls are sub-requests). Business data is wiped every night (suite:demo:load --reset). Search engines are told not
 * to index it (X-Robots-Tag), so a demo never competes with the real site. No effect elsewhere.
 */
final readonly class DemoGuard
{
    private const string CLOSED = '#^/admin/(settings(?!/agents)|logs|user|licence)#';
    private const string FILES = '#^/admin/attachments/#';
    private const string CONTENT_ADMIN = '#^/admin/(service|article|project|announcement|sticky-flash|button|feed-category|feed-provider|shop-item|automation)(/|$)#';
    private const string CONTENT_API = '#^/api/content/(service|article|project|sticky_flash|button|notification|feed_category|feed_provider|shop_item)(/|$)#';

    public function __construct(
        private Security $security,
        #[Autowire('%env(bool:default::SUITE_DEMO)%')]
        private bool $demoInstall,
    ) {
    }

    #[AsEventListener(event: KernelEvents::REQUEST, priority: 4)]
    public function onRequest(RequestEvent $event): void
    {
        $request = $event->getRequest();
        if (!$this->demoInstall || $request->attributes->has('exception')) {
            return; // not a demo, or the error page of a refused request
        }
        $path = $request->getPathInfo();
        $write = !$request->isMethodSafe();
        if ($write && preg_match(self::CONTENT_API, $path) === 1) {
            throw new AccessDeniedHttpException('Demo: website content is read-only.');
        }
        if ($this->security->getUser()?->getUserIdentifier() !== DemoData::LOGIN) {
            return;
        }
        if (preg_match(self::CLOSED, $path) === 1 || ($write && (preg_match(self::CONTENT_ADMIN, $path) === 1 || preg_match(self::FILES, $path) === 1))) {
            throw new AccessDeniedHttpException('Demo: not available with the demo login.');
        }
    }

    #[AsEventListener(event: KernelEvents::RESPONSE, priority: -20)]
    public function onResponse(ResponseEvent $event): void
    {
        if ($this->demoInstall && $event->isMainRequest()) {
            $event->getResponse()->headers->set('X-Robots-Tag', 'noindex, nofollow');
        }
    }
}
