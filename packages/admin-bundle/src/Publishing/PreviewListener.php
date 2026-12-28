<?php

declare(strict_types=1);

namespace AjroudSoftwares\AdminBundle\Publishing;

use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpKernel\Event\ResponseEvent;

/**
 * A page opened with a preview link is never indexed nor cached, and does not give its address to the sites it links
 * to. Runs late, after the listeners of the app that set cache headers.
 *
 * @internal
 */
#[AsEventListener(priority: -500)]
final readonly class PreviewListener
{
    public function __construct(private PreviewLinks $links)
    {
    }

    public function __invoke(ResponseEvent $event): void
    {
        if (!$event->isMainRequest() || !$this->links->isValid($event->getRequest())) {
            return;
        }
        $headers = $event->getResponse()->headers;
        $headers->set('X-Robots-Tag', 'noindex, nofollow');
        $headers->set('Cache-Control', 'private, no-store');
        $headers->set('Referrer-Policy', 'no-referrer');
        $headers->remove('Expires');
        $headers->remove('ETag');
        $headers->remove('Last-Modified');
    }
}
