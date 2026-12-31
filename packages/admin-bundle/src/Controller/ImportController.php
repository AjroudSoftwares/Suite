<?php

declare(strict_types=1);

namespace AjroudSoftwares\AdminBundle\Controller;

use AjroudSoftwares\AdminBundle\Config\Action;
use AjroudSoftwares\AdminBundle\Field\Field;
use AjroudSoftwares\AdminBundle\Import\BackgroundImports;
use AjroudSoftwares\AdminBundle\Import\CsvImporter;
use AjroudSoftwares\AdminBundle\Import\CsvWriter;
use AjroudSoftwares\AdminBundle\Import\ImportHistory;
use AjroudSoftwares\AdminBundle\Import\ImportJob;
use AjroudSoftwares\AdminBundle\Import\ImportRun;
use AjroudSoftwares\AdminBundle\Import\ImportRunner;
use AjroudSoftwares\AdminBundle\Import\ImportSettings;
use AjroudSoftwares\AdminBundle\Import\ImportUndo;
use AjroudSoftwares\AdminBundle\Import\LineImporter;
use AjroudSoftwares\AdminBundle\Import\ProfilePresets;
use AjroudSoftwares\AdminBundle\Import\ProfileStore;
use AjroudSoftwares\AdminBundle\Import\TableFile;
use AjroudSoftwares\AdminBundle\Import\ValueTransformer;
use AjroudSoftwares\AdminBundle\Resource\AdminResource;
use AjroudSoftwares\AdminBundle\Resource\ResourceRegistry;
use AjroudSoftwares\AdminBundle\Twig\LabelTranslator;
use AjroudSoftwares\AdminBundle\Twig\TemplateResolver;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\Session\FlashBagAwareSessionInterface;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;
use Symfony\Component\Security\Csrf\CsrfToken;
use Symfony\Component\Security\Csrf\CsrfTokenManagerInterface;
use Symfony\Contracts\Translation\TranslatorInterface;
use Twig\Environment;

/**
 * The CSV import of an admin (AdminConfig::importable()), in steps on one page (crud/import.html.twig): upload the
 * file (optionally with a saved profile); say where each field comes from (a column or a fixed value, with
 * transformation rules) and whether rows create, update or skip records; save, load, download or upload these
 * settings as a profile; check every row (nothing saved), download the rejected lines, import; undo a recent import.
 * The file and the last rejected lines wait in the session between steps. ?template=csv|xlsx downloads an empty file.
 * With a BackgroundImports service, larger files are accepted and imports above BACKGROUND_FROM lines run there.
 *
 * @internal
 */
final readonly class ImportController
{
    public const int MAX_BYTES = 2 * 1024 * 1024;
    public const int MAX_BACKGROUND_BYTES = 10 * 1024 * 1024;

    public function __construct(
        private ResourceRegistry $registry,
        private CsvImporter $importer,
        private LineImporter $lines,
        private ImportRunner $runner,
        private ProfileStore $profiles,
        private ProfilePresets $presets,
        private ImportHistory $history,
        private ImportUndo $undo,
        private TemplateResolver $templates,
        private Environment $twig,
        private AuthorizationCheckerInterface $authorization,
        private TokenStorageInterface $tokens,
        private CsrfTokenManagerInterface $csrf,
        private UrlGeneratorInterface $urls,
        private LabelTranslator $labels,
        private TranslatorInterface $translator,
        private ?BackgroundImports $background = null,
    ) {
    }

    public function __invoke(Request $request, string $_admin): Response
    {
        $resource = $this->registry->get($_admin);
        if (!$resource->config->isImportable()) {
            throw new NotFoundHttpException(\sprintf('Admin "%s" has no import.', $_admin));
        }
        if (!$this->authorization->isGranted($resource->metadata->attribute(Action::New))) {
            throw new AccessDeniedException(\sprintf('Creating records of admin "%s" denied.', $_admin));
        }
        $fields = $this->importer->fields($resource);
        if (($template = $request->query->getString('template')) !== '') {
            $titles = array_values(array_map(fn (Field $field): string => $this->labels->field($resource, $field), $fields));

            return TableFile::download([$titles], $resource->name() . '-import', $template === 'xlsx');
        }
        $parameters = [
            'fields' => $fields, 'key_fields' => $this->importer->keyFields($resource), 'rules' => ValueTransformer::RULES,
            'modes' => ImportSettings::MODES, 'line_fields' => $this->lines->lineFields($resource), 'profiles' => $this->profiles->names($resource->name(), ProfileStore::IMPORT),
            'presets' => $this->presets->names($resource->name(), ProfileStore::IMPORT),
            'runs' => $this->history->latest($resource->name()), 'background_runs' => $this->background?->progress($resource->name()) ?? [], 'step' => 'upload', 'error' => null, 'errors' => [], 'result' => null,
        ];
        if (!$request->isMethod('POST')) {
            return $this->render($resource, $parameters);
        }
        if (!$this->csrf->isTokenValid(new CsrfToken(self::tokenId($resource), $request->request->getString('_token')))) {
            throw new AccessDeniedException('Invalid CSRF token.');
        }
        $key = 'ajroud_admin_import_' . $resource->name();
        $file = $request->getSession()->get($key . '_file');

        return match ($request->request->getString('_step')) {
            'upload' => $this->upload($request, $resource, $key, $parameters),
            'undo' => $this->undoRun($request, $resource),
            'errors' => ($rejected = TableFile::rows($request->getSession()->get($key . '_rejected'))) !== []
                ? TableFile::download($rejected, $resource->name() . '-rejected', \is_string($file) && str_ends_with(strtolower($file), '.xlsx'))
                : $this->render($resource, ['error' => 'crud.import.expired'] + $parameters, Response::HTTP_UNPROCESSABLE_ENTITY),
            default => $this->mapped($request, $resource, $key, $parameters),
        };
    }

    /** @param array<string, mixed> $parameters */
    private function upload(Request $request, AdminResource $resource, string $key, array $parameters): Response
    {
        $file = $request->files->get('file');
        [$header, $rows] = $file instanceof UploadedFile && $file->isValid() && $file->getSize() <= ($this->background !== null ? self::MAX_BACKGROUND_BYTES : self::MAX_BYTES) ? TableFile::read($file->getPathname()) : [[], []];
        if (!$file instanceof UploadedFile || $header === [] || $rows === []) {
            return $this->render($resource, ['error' => 'crud.import.unreadable'] + $parameters, Response::HTTP_UNPROCESSABLE_ENTITY);
        }
        $request->getSession()->set($key, TableFile::encode([$header, $rows]));
        $request->getSession()->set($key . '_file', $file->getClientOriginalName());
        $profile = $request->request->getString('profile');
        $saved = $profile !== '' ? $this->profiles->load($resource->name(), ProfileStore::IMPORT, $profile) : null;
        $settings = $saved !== null ? ImportSettings::fromArray($saved, $header) : $this->runner->guess($resource, $header);

        $suggested = $saved === null ? $this->presets->recognise($resource->name(), $header) : null;

        return $this->render($resource, ['suggested' => $suggested] + $this->mapping($header, $rows, $settings, $saved !== null ? $profile : '') + $parameters);
    }

    /**
     * Every step once the file is read: profiles (load, save, delete, download, upload), check and import.
     *
     * @param array<string, mixed> $parameters
     */
    private function mapped(Request $request, AdminResource $resource, string $key, array $parameters): Response
    {
        $session = $request->getSession();
        [$header, $rows] = TableFile::table($session->get($key));
        if ($header === []) {
            return $this->render($resource, ['error' => 'crud.import.expired'] + $parameters, Response::HTTP_UNPROCESSABLE_ENTITY);
        }
        $step = $request->request->getString('_step');
        $settings = ImportSettings::fromForm($request->request->all('settings'));
        $name = trim($request->request->getString('profile_name'));
        $selected = $request->request->getString('profile');
        $admin = $resource->name();
        $errors = [];
        if ($step === 'profile_load' && ($saved = $this->profiles->load($admin, ProfileStore::IMPORT, $selected)) !== null) {
            [$settings, $name] = [ImportSettings::fromArray($saved, $header), $selected];
        } elseif ($step === 'profile_upload') {
            $file = $request->files->get('profile_file');
            $json = $file instanceof UploadedFile && $file->isValid() ? json_decode((string) file_get_contents($file->getPathname()), true) : null;
            if (\is_array($json) && \is_array($json['settings'] ?? null)) {
                [$settings, $name] = [ImportSettings::fromArray($json['settings'], $header), \is_string($json['name'] ?? null) ? $json['name'] : $name];
            } else {
                $errors[] = $this->translator->trans('crud.import.profile_unreadable', [], 'AjroudAdmin');
            }
        } elseif ($step === 'profile_json') {
            $json = json_encode(['admin' => $admin, 'name' => $name !== '' ? $name : $admin, 'settings' => $settings->toArray()], \JSON_PRETTY_PRINT | \JSON_UNESCAPED_UNICODE | \JSON_THROW_ON_ERROR);

            return CsvWriter::download($json, ($name !== '' ? preg_replace('/[^\w-]+/u', '-', $name) : $admin) . '.json', 'application/json');
        } elseif ($step === 'profile_save' || $step === 'profile_delete') {
            $target = $step === 'profile_save' ? $name : $selected;
            if ($target === '') {
                $errors[] = $this->translator->trans('crud.import.profile_name_required', [], 'AjroudAdmin');
            } else {
                $step === 'profile_save' ? $this->profiles->save($admin, ProfileStore::IMPORT, $target, $settings->toArray()) : $this->profiles->delete($admin, ProfileStore::IMPORT, $target);
                $this->flash($request, 'success', $this->translator->trans('crud.import.profile_' . match (true) {
                    $step === 'profile_save' => 'saved',
                    $this->presets->get($admin, ProfileStore::IMPORT, $target) !== null => 'restored',
                    default => 'deleted',
                }, ['%name%' => $target], 'AjroudAdmin'));
                $parameters['profiles'] = $this->profiles->names($admin, ProfileStore::IMPORT);
            }
        }
        $parameters = $this->mapping($header, $rows, $settings, $name) + $parameters;
        if (!\in_array($step, ['check', 'import'], true) || $errors !== []) {
            return $this->render($resource, ['errors' => $errors] + $parameters, $errors === [] ? Response::HTTP_OK : Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        $errors = $settings->ruleErrors();
        if ($settings->mode !== ImportSettings::CREATE && $settings->keys === []) {
            $errors[] = $this->translator->trans('crud.import.keys_required', [], 'AjroudAdmin');
        }
        if (\in_array($settings->mode, [ImportSettings::UPDATE, ImportSettings::UPSERT], true) && !$this->canEdit($resource)) {
            $errors[] = $this->translator->trans('crud.import.update_denied', [], 'AjroudAdmin');
        }
        if ($errors !== []) {
            return $this->render($resource, ['errors' => $errors] + $parameters, Response::HTTP_UNPROCESSABLE_ENTITY);
        }
        $save = $step === 'import';
        if ($save && $this->background !== null && \count($rows) > BackgroundImports::BACKGROUND_FROM) {
            $file = $session->get($key . '_file');
            $rows = \array_slice($rows, 0, $this->background->maxRows());
            $this->background->start(new ImportJob($admin, $header, $rows, $settings, \is_string($file) ? $file : '', $name !== '' ? $name : null, $this->tokens->getToken()?->getUserIdentifier()));
            $session->remove($key);
            $this->flash($request, 'success', $this->translator->trans('crud.import.background', ['%total%' => \count($rows)], 'AjroudAdmin'));

            return new RedirectResponse($this->urls->generate($resource->metadata->routePrefix() . 'import'));
        }
        $result = $this->runner->run($resource, $header, $rows, $settings, $save);
        $rejected = [[...$header, $this->translator->trans('crud.import.problem', [], 'AjroudAdmin')]];
        foreach ($result['errors'] as $line => $messages) {
            $rejected[] = [...$rows[$line - 2] ?? [], implode(' · ', $messages)];
        }
        $session->set($key . '_rejected', TableFile::encode($rejected));
        if (!$save) {
            return $this->render($resource, ['result' => $result, 'checked' => true] + $parameters);
        }
        $session->remove($key);
        $counts = ['created' => $result['created'], 'updated' => $result['updated'], 'skipped' => $result['skipped'], 'rejected' => \count($result['errors'])];
        if ($result['changes'] !== []) {
            $file = $session->get($key . '_file');
            $this->history->record(new ImportRun(bin2hex(random_bytes(8)), $admin, \is_string($file) ? $file : '', $name !== '' ? $name : null, $this->tokens->getToken()?->getUserIdentifier(), new \DateTimeImmutable(), $counts, $result['changes']));
        }
        $this->flash($request, $result['errors'] === [] ? 'success' : 'warning', $this->translator->trans('crud.import.done', ['%created%' => $counts['created'], '%updated%' => $counts['updated'], '%skipped%' => $counts['skipped'] + $counts['rejected']], 'AjroudAdmin') . ($result['lines'] > 0 ? ' ' . $this->translator->trans('crud.import.lines_count', ['%lines%' => $result['lines']], 'AjroudAdmin') : ''));
        if ($result['errors'] === []) {
            return new RedirectResponse($this->urls->generate($resource->metadata->routeName(Action::Index)));
        }

        return $this->render($resource, ['step' => 'done', 'result' => $result] + $parameters);
    }

    private function undoRun(Request $request, AdminResource $resource): Response
    {
        $run = $this->history->get($request->request->getString('run'));
        if ($run === null || $run->admin !== $resource->name() || !$run->canUndo()) {
            throw new NotFoundHttpException('No import to undo.');
        }
        if ($run->counts['updated'] > 0 && !$this->canEdit($resource)) {
            throw new AccessDeniedException(\sprintf('Editing records of admin "%s" denied.', $resource->name()));
        }
        $result = $this->undo->undo($run);
        $this->history->record($run->undone());
        $this->flash($request, $result['kept'] === 0 ? 'success' : 'warning', $this->translator->trans('crud.import.undone', ['%undone%' => $result['undone'], '%kept%' => $result['kept']], 'AjroudAdmin'));

        return new RedirectResponse($this->urls->generate($resource->metadata->routePrefix() . 'import'));
    }

    /**
     * Parameters of the mapping step, with the columns a profile expects that this file lacks.
     *
     * @param list<string>       $header
     * @param list<list<string>> $rows
     *
     * @return array<string, mixed>
     */
    private function mapping(array $header, array $rows, ImportSettings $settings, string $profile): array
    {
        $columns = [...array_column($settings->fields, 'column'), ...array_column($settings->lines['fields'] ?? [], 'column'), $settings->lines['group'] ?? null];
        $missing = array_values(array_unique(array_diff(array_filter($columns), $header)));

        return ['step' => 'map', 'header' => $header, 'rows' => $rows, 'import' => $settings, 'profile_name' => $profile, 'missing' => $missing];
    }

    private function canEdit(AdminResource $resource): bool
    {
        return $resource->isEnabled(Action::Edit) && $this->authorization->isGranted($resource->metadata->attribute(Action::Edit));
    }

    /** CSRF token id of the import form of an admin. */
    public static function tokenId(AdminResource $resource): string
    {
        return 'ajroud_admin_import_' . $resource->name();
    }

    /** @param array<string, mixed> $parameters */
    private function render(AdminResource $resource, array $parameters, int $status = Response::HTTP_OK): Response
    {
        $html = $this->twig->render($this->templates->resolve('crud/import.html.twig', $resource->name()), [
            'resource' => $resource,
            'token' => $this->csrf->getToken(self::tokenId($resource))->getValue(),
            'max_rows' => $this->background?->maxRows() ?? CsvImporter::MAX_ROWS,
            'check_rows' => CsvImporter::MAX_ROWS,
        ] + $parameters);

        return new Response($html, $status);
    }

    private function flash(Request $request, string $type, string $message): void
    {
        $session = $request->hasSession() ? $request->getSession() : null;
        if ($session instanceof FlashBagAwareSessionInterface) {
            $session->getFlashBag()->add($type, $message);
        }
    }
}
