<?php

declare(strict_types=1);

namespace AjroudSoftwares\AdminBundle\Config;

/**
 * The bundle-wide configuration (ajroud_admin.* keys), as one immutable object.
 * Available in templates as admin_settings().
 */
final readonly class AdminSettings
{
    private const array RTL_LANGUAGES = ['ar', 'fa', 'he', 'ur'];

    /**
     * @param non-empty-list<string> $locales
     * @param non-empty-list<string> $contentLocales
     */
    public function __construct(
        public string $title,
        public string $role,
        public array $locales,
        public string $templatesDir,
        public string $primaryColor,
        public array $contentLocales = ['en'],
    ) {
    }

    /** The content language stored in the entity's own columns; the others are translations. */
    public function defaultContentLocale(): string
    {
        return $this->contentLocales[0];
    }

    public function defaultLocale(): string
    {
        return $this->locales[0];
    }

    public function supportsLocale(string $locale): bool
    {
        return \in_array($locale, $this->locales, true);
    }

    public function isRtl(string $locale): bool
    {
        return \in_array(strtolower(substr($locale, 0, 2)), self::RTL_LANGUAGES, true);
    }

    /** The primary color as "r, g, b", the format Bootstrap's --bs-*-rgb variables expect. */
    public function primaryRgb(): string
    {
        return implode(', ', array_map(hexdec(...), str_split(substr($this->primaryColor, 1), 2)));
    }
}
