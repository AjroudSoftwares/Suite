<?php

declare(strict_types=1);

namespace AjroudSoftwares\AdminBundle\Twig;

use AjroudSoftwares\AdminBundle\Http\AdminResponse;
use AjroudSoftwares\AdminBundle\Config\AdminSettings;
use AjroudSoftwares\AdminBundle\Menu\MenuBuilder;
use AjroudSoftwares\AdminBundle\Menu\MenuEntry;
use AjroudSoftwares\AdminBundle\Resource\ResourceRegistry;
use AjroudSoftwares\AdminBundle\Routing\AdminRouteLoader;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Security\Http\Logout\LogoutUrlGenerator;
use Twig\Extension\AbstractExtension;
use Twig\TwigFunction;

/**
 * Twig functions of the bundle. Each one is documented in docs/reference/twig-functions.md
 * (a test fails if a function is missing there).
 *
 * @internal
 */
final class AdminExtension extends AbstractExtension
{
    public function __construct(
        private readonly AdminSettings $settings,
        private readonly MenuBuilder $menu,
        private readonly IconRenderer $icons,
        private readonly TemplateResolver $templates,
        private readonly ?LogoutUrlGenerator $logoutUrls = null,
        private readonly ?RequestStack $requests = null,
        private readonly ?ResourceRegistry $registry = null,
        private readonly ?UrlGeneratorInterface $urls = null,
    ) {
    }

    public function getFunctions(): array
    {
        return [
            new TwigFunction('admin_settings', $this->settings(...)),
            new TwigFunction('admin_menu', $this->menu(...)),
            new TwigFunction('admin_icon', $this->icon(...), ['is_safe' => ['html']]),
            new TwigFunction('admin_template', $this->templates->resolve(...)),
            new TwigFunction('admin_layout', $this->layout(...)),
            new TwigFunction('admin_logout_url', $this->logoutUrl(...)),
            new TwigFunction('admin_two_factor_url', $this->twoFactorUrl(...)),
            new TwigFunction('admin_locale_name', $this->localeName(...)),
        ];
    }

    /**
     * The layout pages extend: the full layout, or _modal.html.twig (title and content only) when admin.js loads the
     * page into a dialog (request header X-Admin-Modal). One template serves both.
     */
    public function layout(?string $admin = null): string
    {
        $modal = ($request = $this->requests?->getCurrentRequest()) !== null && AdminResponse::isModal($request);

        return $this->templates->resolve($modal ? '_modal.html.twig' : 'layout.html.twig', $admin);
    }

    /** The page where people set up the second step of their own login, or null when the module is off. */
    public function twoFactorUrl(): ?string
    {
        return $this->registry?->hasModule('two_factor') === true ? $this->urls?->generate(AdminRouteLoader::TWO_FACTOR) : null;
    }

    /** Logout URL of the current firewall, or null when it has no logout configured. */
    public function logoutUrl(): ?string
    {
        try {
            return $this->logoutUrls?->getLogoutPath();
        } catch (\InvalidArgumentException) {
            return null;
        }
    }

    /** "Français" for "fr", in its own language; the code itself when ext-intl is missing. */
    public function localeName(string $locale): string
    {
        $name = class_exists(\Locale::class) ? \Locale::getDisplayLanguage($locale, $locale) : '';

        return $name !== '' && $name !== $locale ? mb_convert_case($name, \MB_CASE_TITLE) : strtoupper($locale);
    }

    public function settings(): AdminSettings
    {
        return $this->settings;
    }

    /** @return list<MenuEntry> */
    public function menu(): array
    {
        return $this->menu->build();
    }

    /** @param array<string, string> $attributes */
    public function icon(string $icon, array $attributes = []): string
    {
        return $this->icons->render($icon, $attributes);
    }
}
