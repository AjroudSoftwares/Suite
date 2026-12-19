<?php

declare(strict_types=1);

namespace AjroudSoftwares\AdminBundle\Controller;

use AjroudSoftwares\AdminBundle\Config\Action;
use AjroudSoftwares\AdminBundle\Export\ExportSettings;
use AjroudSoftwares\AdminBundle\Export\Period;
use AjroudSoftwares\AdminBundle\Export\ProfileExporter;
use AjroudSoftwares\AdminBundle\Form\TranslationFields;
use AjroudSoftwares\AdminBundle\Import\ProfilePresets;
use AjroudSoftwares\AdminBundle\Import\ProfileStore;
use AjroudSoftwares\AdminBundle\Resource\AdminResource;
use AjroudSoftwares\AdminBundle\Resource\ResourceRegistry;
use AjroudSoftwares\AdminBundle\Twig\TemplateResolver;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\Session\FlashBagAwareSessionInterface;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;
use Symfony\Component\Security\Csrf\CsrfToken;
use Symfony\Component\Security\Csrf\CsrfTokenManagerInterface;
use Symfony\Contracts\Translation\TranslatorInterface;
use Twig\Environment;

/**
 * The export page of an admin (crud/export.html.twig): choose and order the columns (fields of related records
 * included), the format and its options, a period; preview, download; save, load, download or upload these settings
 * as an export profile. ?profile=<name>&download=1 downloads with a saved profile at once (the list's "Export"
 * menu); `list` carries the list's query string, so the list's search and filters can apply.
 *
 * @internal
 */
final readonly class ExportController
{
    public function __construct(
        private ResourceRegistry $registry,
        private ProfileExporter $exporter,
        private ProfileStore $profiles,
        private ProfilePresets $presets,
        private TemplateResolver $templates,
        private Environment $twig,
        private AuthorizationCheckerInterface $authorization,
        private CsrfTokenManagerInterface $csrf,
        private TranslationFields $translations,
        private TranslatorInterface $translator,
    ) {
    }

    public function __invoke(Request $request, string $_admin): Response
    {
        $this->translations->prepare();
        $resource = $this->registry->get($_admin);
        if (!$this->authorization->isGranted($resource->metadata->attribute(Action::Index))) {
            throw new AccessDeniedException(\sprintf('Access to admin "%s" denied.', $_admin));
        }
        $admin = $resource->name();
        $list = $request->isMethod('POST') ? $request->request->getString('list') : $request->query->getString('list');
        $name = trim($request->isMethod('POST') ? $request->request->getString('profile_name') : $request->query->getString('profile'));
        $errors = [];

        if (!$request->isMethod('POST')) {
            $saved = $name !== '' ? $this->profiles->load($admin, ProfileStore::EXPORT, $name) : null;
            if ($name !== '' && $saved === null) {
                throw new NotFoundHttpException(\sprintf('No export profile "%s".', $name));
            }
            $settings = $saved !== null ? ExportSettings::fromArray($saved) : new ExportSettings($this->exporter->defaultColumns($resource));
            $format = $request->query->getString('format');
            if (\in_array($format, ExportSettings::FORMATS, true)) {
                $settings = ExportSettings::fromArray(['format' => $format] + $settings->toArray());
            }
            if (($saved !== null || $format !== '') && $request->query->getBoolean('download')) {
                return $this->exporter->export($admin, $settings->toArray(), self::query($list))->response();
            }

            return $this->render($resource, $settings, $name, $list, true, $errors);
        }
        if (!$this->csrf->isTokenValid(new CsrfToken(self::tokenId($resource), $request->request->getString('_token')))) {
            throw new AccessDeniedException('Invalid CSRF token.');
        }
        $step = $request->request->getString('_step');
        $settings = self::settings($request->request->all('settings'));
        $useList = $request->request->getBoolean('use_list');
        $selected = $request->request->getString('profile');

        if ($step === 'profile_load' && ($saved = $this->profiles->load($admin, ProfileStore::EXPORT, $selected)) !== null) {
            [$settings, $name] = [ExportSettings::fromArray($saved), $selected];
        } elseif ($step === 'profile_upload') {
            $file = $request->files->get('profile_file');
            $json = $file instanceof UploadedFile && $file->isValid() ? json_decode((string) file_get_contents($file->getPathname()), true) : null;
            if (\is_array($json) && \is_array($json['settings'] ?? null)) {
                [$settings, $name] = [ExportSettings::fromArray($json['settings']), \is_string($json['name'] ?? null) ? $json['name'] : $name];
            } else {
                $errors[] = $this->translator->trans('crud.import.profile_unreadable', [], 'AjroudAdmin');
            }
        } elseif ($step === 'profile_json') {
            $json = json_encode(['admin' => $admin, 'kind' => ProfileStore::EXPORT, 'name' => $name !== '' ? $name : $admin, 'settings' => $settings->toArray()], \JSON_PRETTY_PRINT | \JSON_UNESCAPED_UNICODE | \JSON_THROW_ON_ERROR);

            return new Response($json, Response::HTTP_OK, ['Content-Type' => 'application/json', 'Content-Disposition' => \sprintf('attachment; filename="%s.json"', $name !== '' ? preg_replace('/[^\w-]+/u', '-', $name) : $admin . '-export')]);
        } elseif ($step === 'profile_save' || $step === 'profile_delete') {
            $target = $step === 'profile_save' ? $name : $selected;
            if ($target === '') {
                $errors[] = $this->translator->trans('crud.import.profile_name_required', [], 'AjroudAdmin');
            } else {
                $step === 'profile_save' ? $this->profiles->save($admin, ProfileStore::EXPORT, $target, $settings->toArray()) : $this->profiles->delete($admin, ProfileStore::EXPORT, $target);
                $this->flash($request, $this->translator->trans('crud.import.profile_' . match (true) {
                    $step === 'profile_save' => 'saved',
                    $this->presets->get($admin, ProfileStore::EXPORT, $target) !== null => 'restored',
                    default => 'deleted',
                }, ['%name%' => $target], 'AjroudAdmin'));
            }
        } elseif ($step === 'download' && $settings->columns !== []) {
            return $this->exporter->export($admin, $settings->toArray(), $useList ? self::query($list) : [])->response();
        }
        if ($settings->columns === []) {
            $errors[] = $this->translator->trans('crud.export_page.no_columns', [], 'AjroudAdmin');
        }
        $preview = $step === 'preview' && $errors === [] ? [
            'titles' => $this->exporter->titles($resource, $settings),
            'rows' => $this->exporter->rows($resource, $settings, $useList ? self::query($list) : [], 10),
        ] : null;

        return $this->render($resource, $settings, $name, $list, $useList, $errors, $preview);
    }

    /** CSRF token id of the export form of an admin. */
    public static function tokenId(AdminResource $resource): string
    {
        return 'ajroud_admin_export_' . $resource->name();
    }

    /**
     * Settings from the export form: column rows (position, path, title; an empty path removes the row), options.
     *
     * @param array<mixed> $form
     */
    private static function settings(array $form): ExportSettings
    {
        $rows = array_filter(\is_array($form['columns'] ?? null) ? $form['columns'] : [], \is_array(...));
        $position = static fn (array $row): int => is_numeric($row['position'] ?? null) ? (int) $row['position'] : 0;
        uasort($rows, static fn (array $a, array $b): int => $position($a) <=> $position($b));

        return ExportSettings::fromArray(['columns' => array_values($rows), 'header' => (bool) ($form['header'] ?? false)] + $form);
    }

    /** @return array<string, mixed> the list's query parameters, from its query string */
    private static function query(string $list): array
    {
        parse_str($list, $query);

        return array_filter($query, static fn (mixed $value, int|string $key): bool => \is_string($key) && \in_array($key, ['q', 'filter', 'sort', 'direction'], true), \ARRAY_FILTER_USE_BOTH);
    }

    /**
     * @param list<string>                                                       $errors
     * @param array{titles: list<string>, rows: list<list<scalar|null>>}|null $preview
     */
    private function render(AdminResource $resource, ExportSettings $settings, string $name, string $list, bool $useList, array $errors, ?array $preview = null): Response
    {
        $html = $this->twig->render($this->templates->resolve('crud/export.html.twig', $resource->name()), [
            'resource' => $resource,
            'token' => $this->csrf->getToken(self::tokenId($resource))->getValue(),
            'columns' => $this->exporter->columns($resource),
            'date_fields' => $this->exporter->dateFields($resource),
            'export' => $settings,
            'profiles' => $this->profiles->names($resource->name(), ProfileStore::EXPORT),
            'presets' => $this->presets->names($resource->name(), ProfileStore::EXPORT),
            'profile_name' => $name,
            'list' => $list,
            'use_list' => $useList && $list !== '',
            'errors' => $errors,
            'preview' => $preview,
            'formats' => ExportSettings::FORMATS,
            'delimiters' => ExportSettings::DELIMITERS,
            'encodings' => ExportSettings::ENCODINGS,
            'date_formats' => ExportSettings::DATE_FORMATS,
            'ranges' => Period::RANGES,
        ]);

        return new Response($html, $errors === [] ? Response::HTTP_OK : Response::HTTP_UNPROCESSABLE_ENTITY);
    }

    private function flash(Request $request, string $message): void
    {
        $session = $request->hasSession() ? $request->getSession() : null;
        if ($session instanceof FlashBagAwareSessionInterface) {
            $session->getFlashBag()->add('success', $message);
        }
    }
}
