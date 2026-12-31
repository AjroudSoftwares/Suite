<?php

declare(strict_types=1);

namespace App\EventListener;

use AjroudSoftwares\AdminBundle\EventListener\LocaleListener;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\KernelEvents;

/**
 * The language chosen in the admin, for our own pages under /admin (pipeline, settings, the modules' pages): the bundle
 * applies it to its own routes only.
 */
#[AsEventListener(event: KernelEvents::REQUEST, priority: 19)] // after the bundle's (20), before the translator's (15)
final readonly class AdminPagesLocaleListener
{
    /** @param string $locales the product's languages, "fr|en|…" */
    public function __construct(#[Autowire('%app.locales%')] private string $locales)
    {
    }

    public function __invoke(RequestEvent $event): void
    {
        $request = $event->getRequest();
        if (!$event->isMainRequest() || !str_starts_with($request->getPathInfo(), '/admin/') || str_starts_with($request->attributes->getString('_route'), 'ajroud_admin_') || !$request->hasSession()) {
            return;
        }
        $asked = $request->query->getString('_locale');
        if (\in_array($asked, explode('|', $this->locales), true)) {
            $request->getSession()->set(LocaleListener::SESSION_KEY, $asked);
        }
        $chosen = $request->hasPreviousSession() || $asked !== '' ? $request->getSession()->get(LocaleListener::SESSION_KEY) : null;
        if (\is_string($chosen) && \in_array($chosen, explode('|', $this->locales), true)) {
            $request->setLocale($chosen);
        }
    }
}
