<?php

declare(strict_types=1);

namespace App\EventListener;

use App\EventSubscriber\PublicCacheSubscriber;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\KernelEvents;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/**
 * The admin, documents and the client space exist in every language of the product; the public pages only in those of
 * app.site_locales (company profile). A public page asked for in another one opens in the closest one the site has.
 */
#[AsEventListener(event: KernelEvents::REQUEST, priority: 24)] // after the router (32)
final readonly class SiteLocaleListener
{
    /** @param non-empty-list<string> $siteLocales */
    public function __construct(
        private UrlGeneratorInterface $urls,
        #[Autowire('%app.site_locales%')]
        private array $siteLocales,
    ) {
    }

    public function __invoke(RequestEvent $event): void
    {
        $request = $event->getRequest();
        $locale = $request->attributes->get('_locale');
        if (!$event->isMainRequest() || !$request->isMethodCacheable() || !\is_string($locale) || \in_array($locale, $this->siteLocales, true) || !PublicCacheSubscriber::isPublicPage($request)) {
            return;
        }
        /** @var array<string, mixed> $parameters */
        $parameters = $request->attributes->get('_route_params', []);
        $response = new RedirectResponse($this->urls->generate(
            $request->attributes->getString('_route'),
            ['_locale' => $request->getPreferredLanguage($this->siteLocales) ?? $this->siteLocales[0]] + $parameters + $request->query->all(),
        ));
        $response->setVary('Accept-Language');
        $event->setResponse($response);
    }
}
