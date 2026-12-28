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
     * @param array<string, array{view: list<string>, edit: list<string>, delete: list<string>, publish?: list<string>}> $access role => admin names
     */
    public function __construct(
        public string $title,
        public string $role,
        public array $locales,
        public string $templatesDir,
        public string $primaryColor,
        public array $contentLocales = ['en'],
        public array $access = [],
    ) {
    }

    /**
     * Roles that ajroud_admin.access lets use a page of an admin, besides the admin's own role. Null: its custom actions.
     *
     * @return list<string>
     */
    public function rolesFor(string $admin, ?Action $action): array
    {
        $levels = match ($action) {
            Action::Delete => ['delete'],
            Action::New, Action::Edit, null => ['edit'],
            default => ['view', 'edit', 'delete', 'publish'],
        };

        return $this->rolesWith($admin, $levels);
    }

    /** @return list<string> roles that ajroud_admin.access lets publish the records of an admin, besides the admin's own role */
    public function publishersOf(string $admin): array
    {
        return $this->rolesWith($admin, ['publish']);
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

    /**
     * @param list<string> $levels
     *
     * @return list<string>
     */
    private function rolesWith(string $admin, array $levels): array
    {
        return array_keys(array_filter(
            $this->access,
            static fn (array $access): bool => array_any($levels, static fn (string $level): bool => \in_array($admin, $access[$level] ?? [], true)),
        ));
    }
}
