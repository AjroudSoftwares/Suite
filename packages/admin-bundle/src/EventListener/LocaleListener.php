<?php

declare(strict_types=1);

namespace AjroudSoftwares\AdminBundle\EventListener;

use AjroudSoftwares\AdminBundle\Config\AdminSettings;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\KernelEvents;

/**
 * Admin pages have no locale in their URL: the language comes from ?_locale=xx (the language menu), is kept in the
 * session, and falls back to the first configured locale.
 *
 * Runs after the router (32), before the translator picks up the request locale (LocaleAwareListener, 15).
 *
 * @internal
 */
#[AsEventListener(event: KernelEvents::REQUEST, priority: 20)]
final readonly class LocaleListener
{
    public const string SESSION_KEY = '_ajroud_admin_locale';

    public function __construct(private AdminSettings $settings)
    {
    }

    public function __invoke(RequestEvent $event): void
    {
        $request = $event->getRequest();
        $route = $request->attributes->get('_route');
        if (!$event->isMainRequest() || !\is_string($route) || !str_starts_with($route, 'ajroud_admin_')) {
            return;
        }
        $session = $request->hasSession() ? $request->getSession() : null;
        $asked = $request->query->getString('_locale');
        if ($asked !== '' && $this->settings->supportsLocale($asked)) {
            $session?->set(self::SESSION_KEY, $asked);
            $request->setLocale($asked);

            return;
        }
        $stored = $session?->get(self::SESSION_KEY);
        $request->setLocale(\is_string($stored) && $this->settings->supportsLocale($stored) ? $stored : $this->settings->defaultLocale());
    }
}
