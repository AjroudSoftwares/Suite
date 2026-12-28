<?php

declare(strict_types=1);

namespace AjroudSoftwares\AdminBundle\Publishing;

use AjroudSoftwares\AdminBundle\Resource\AdminResource;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\UriSigner;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/**
 * Links that show a record on the site before it is published: signed, for a few days. Whoever has the link sees the
 * page; the controller of the page asks isValid(). See docs/how-to/preview-content.md.
 */
final readonly class PreviewLinks
{
    /** Query parameter present in every preview link. */
    public const string PARAMETER = 'preview';
    /** Days a link can be made for. */
    public const array DAYS = [1, 7, 30];

    public function __construct(private UriSigner $signer, private UrlGeneratorInterface $urls)
    {
    }

    /** Whether the page was opened with a preview link that is still valid, for exactly this address. */
    public function isValid(Request $request): bool
    {
        return $request->query->has(self::PARAMETER) && $this->signer->checkRequest($request);
    }

    /** @internal used by the admin's preview page */
    public function url(AdminResource $resource, object $record, string $locale, int $days): string
    {
        $rules = $resource->config->getPreview() ?? throw new \LogicException(\sprintf('Admin "%s" does not call $config->preview().', $resource->name()));
        $url = $this->urls->generate($rules->route, ($rules->parameters)($record, $locale) + [self::PARAMETER => 1], UrlGeneratorInterface::ABSOLUTE_URL);

        return $this->signer->sign($url, new \DateTimeImmutable(\sprintf('+%d days', $days)));
    }
}
