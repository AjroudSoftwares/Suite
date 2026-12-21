<?php

declare(strict_types=1);

namespace App\Controller;

use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Sends visitors to the locale-prefixed URLs: "/" and URLs without a locale (language negotiated), and the URLs
 * used before 2026-11, with the locale at the end (/services/fr -> /fr/services, permanent).
 */
final class LocaleRedirectController extends AbstractController
{
    private const LEGACY_PATHS = 'services|contact|aboutus|terms|support|login|meteo/privacy|meeting/\d+|myspace(?:/[^/]+)?';

    /** Cookie written by assets/app.js when the visitor picks a language. */
    private const COOKIE = 'lang';

    #[Route('/', name: 'home')]
    public function home(Request $request): Response
    {
        return $this->negotiated($request, '');
    }

    #[Route('/{path}/{locale}', name: 'legacy_localized', requirements: ['path' => self::LEGACY_PATHS, 'locale' => '%app.locales%'])]
    public function localized(Request $request, string $path, string $locale): Response
    {
        return $this->to($request, $locale, '/' . $path, Response::HTTP_MOVED_PERMANENTLY);
    }

    #[Route('/{path}', name: 'legacy', requirements: ['path' => self::LEGACY_PATHS])]
    public function unlocalized(Request $request, string $path): Response
    {
        return $this->negotiated($request, '/' . $path);
    }

    private function negotiated(Request $request, string $path): Response
    {
        /** @var non-empty-list<string> $locales */
        $locales = $this->getParameter('app.site_locales');
        $locale = $request->cookies->getString(self::COOKIE);
        if (!in_array($locale, $locales, true)) {
            $locale = $request->getPreferredLanguage($locales) ?? $locales[0];
        }
        $response = $this->to($request, $locale, $path, Response::HTTP_FOUND);
        $response->setVary(['Accept-Language', 'Cookie']);

        return $response;
    }

    private function to(Request $request, string $locale, string $path, int $status): RedirectResponse
    {
        $path = preg_replace('#^/myspace/.+#', '/myspace', $path); // old URLs carried a username
        $query = $request->query->all();
        unset($query['switch_locale']); // old language-switch flag
        $url = $request->getBaseUrl() . '/' . $locale . $path . ($query ? '?' . http_build_query($query) : '');

        return new RedirectResponse($url, $status);
    }
}
