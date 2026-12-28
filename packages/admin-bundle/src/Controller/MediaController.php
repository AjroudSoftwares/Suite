<?php

declare(strict_types=1);

namespace AjroudSoftwares\AdminBundle\Controller;

use AjroudSoftwares\AdminBundle\Form\UploadFields;
use AjroudSoftwares\AdminBundle\Http\AdminResponse;
use AjroudSoftwares\AdminBundle\Media\MediaLibrary;
use AjroudSoftwares\AdminBundle\Media\MediaType;
use AjroudSoftwares\AdminBundle\Media\MediaUsage;
use AjroudSoftwares\AdminBundle\Routing\AdminRouteLoader;
use AjroudSoftwares\AdminBundle\Security\MediaVoter;
use AjroudSoftwares\AdminBundle\Twig\TemplateResolver;
use AjroudSoftwares\AdminBundle\Upload\FileStorage;
use AjroudSoftwares\AdminBundle\Upload\RecordFiles;
use Symfony\Component\Form\FormFactoryInterface;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;
use Symfony\Component\Security\Csrf\CsrfToken;
use Symfony\Component\Security\Csrf\CsrfTokenManagerInterface;
use Symfony\Component\Validator\Validator\ValidatorInterface;
use Twig\Environment;

/**
 * The media library: its images with a search and an upload, the page of one image, and the list an image field picks
 * from.
 *
 * @internal
 */
final readonly class MediaController
{
    public const string CSRF_ID = 'ajroud_admin_media';
    private const string FOLDER = 'library';

    public function __construct(
        private MediaLibrary $library,
        private MediaUsage $usage,
        private FileStorage $storage,
        private RecordFiles $files,
        private FormFactoryInterface $forms,
        private ValidatorInterface $validator,
        private AuthorizationCheckerInterface $authorization,
        private CsrfTokenManagerInterface $csrf,
        private UrlGeneratorInterface $urls,
        private TemplateResolver $templates,
        private Environment $twig,
    ) {
    }

    public function index(Request $request): Response
    {
        $this->deny();
        $errors = [];
        if ($request->isMethod('POST')) {
            if (!$this->csrf->isTokenValid(new CsrfToken(self::CSRF_ID, $request->request->getString('_token')))) {
                throw new AccessDeniedException('Invalid CSRF token.');
            }
            $errors = $this->upload($request);
            if ($errors === []) {
                return AdminResponse::done($request, $this->urls->generate(AdminRouteLoader::MEDIA));
            }
        }

        return $this->list($request, 'media/index.html.twig', $errors);
    }

    /** The same list, as buttons, in the dialog of an image field. */
    public function pick(Request $request): Response
    {
        $this->deny();

        return $this->list($request, 'media/pick.html.twig');
    }

    public function edit(Request $request, int $id): Response
    {
        $this->deny();
        $media = $this->library->find($id) ?? throw new NotFoundHttpException('No such image.');
        $form = $this->forms->createNamed('media', MediaType::class, ['alts' => $media->getAlts(), 'credit' => $media->credit, 'licence' => $media->licence]);
        $form->handleRequest($request);
        $isUsed = $this->files->isUsedByRecords($media->file);
        if ($form->isSubmitted() && $form->isValid()) {
            if ($request->request->has('delete')) {
                if (!$isUsed) {
                    $this->library->remove($media);
                    $this->files->deleteUnused([$media->file]);
                }
            } else {
                /** @var array{alts: array<string, string|null>, credit: string|null, licence: string|null} $data */
                $data = $form->getData();
                $media->describe($data['alts'], $data['credit'], $data['licence']);
                $this->library->save();
            }

            return AdminResponse::done($request, $this->urls->generate(AdminRouteLoader::MEDIA));
        }

        return new Response($this->twig->render($this->templates->resolve('media/edit.html.twig'), [
            'media' => $media, 'form' => $form->createView(), 'usage' => $this->usage->of($media->file), 'is_used' => $isUsed,
        ]), $form->isSubmitted() ? Response::HTTP_UNPROCESSABLE_ENTITY : Response::HTTP_OK);
    }

    /** @param list<string> $errors */
    private function list(Request $request, string $template, array $errors = []): Response
    {
        $text = $request->query->getString('q');
        $undescribed = $request->query->getBoolean('undescribed');
        $page = max(1, $request->query->getInt('page', 1));
        [$items, $total] = $this->library->search($text, $undescribed, $page);

        return new Response($this->twig->render($this->templates->resolve($template), [
            'items' => $items, 'total' => $total, 'page' => $page, 'pages' => max(1, (int) ceil($total / MediaLibrary::PER_PAGE)),
            'search' => $text, 'undescribed' => $undescribed, 'errors' => $errors, 'types' => UploadFields::IMAGE_TYPES,
        ]), $errors !== [] ? Response::HTTP_UNPROCESSABLE_ENTITY : Response::HTTP_OK);
    }

    /** @return list<string> what was refused; the other files are in the library */
    private function upload(Request $request): array
    {
        $errors = [];
        $files = $request->files->all()['files'] ?? [];
        foreach (\is_array($files) ? $files : [$files] as $file) {
            if (!$file instanceof UploadedFile) {
                continue;
            }
            $name = $file->getClientOriginalName();
            $problems = $this->validator->validate($file, [UploadFields::constraint()]);
            if (\count($problems) > 0) {
                $errors[] = $name . ': ' . $problems[0]?->getMessage();
                continue;
            }
            $this->library->add($this->storage->store($file, self::FOLDER), $name);
        }

        return $errors;
    }

    private function deny(): void
    {
        if (!$this->authorization->isGranted(MediaVoter::ATTRIBUTE)) {
            throw new AccessDeniedException('The media library is for those who edit records with images.');
        }
    }
}
