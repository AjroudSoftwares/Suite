<?php

declare(strict_types=1);

namespace App\Controller\Api;

use App\Api\AgentAccess;
use App\Api\ContentApiWrites;
use App\Api\ContentResources;
use App\Entity\Article;
use App\Entity\Service;
use App\Service\ArticlePages;
use App\Service\ServicePages;
use DateTime;
use DateTimeImmutable;
use DateTimeInterface;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\EntityManagerInterface;
use Gedmo\Translatable\Entity\Repository\TranslationRepository;
use Gedmo\Translatable\Entity\Translation;
use Gedmo\Translatable\Translatable;
use Gedmo\Translatable\TranslatableListener;
use InvalidArgumentException;
use Psr\Log\LoggerInterface;
use Stringable;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\PropertyAccess\PropertyAccess;
use Symfony\Component\PropertyAccess\PropertyAccessorInterface;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;
use Symfony\Component\Uid\AbstractUid;
use Symfony\Component\Validator\Validator\ValidatorInterface;
use Throwable;

/**
 * @phpstan-import-type ApiResource from ContentResources
 *
 * Data API: read and update the application's data with a token. Content resources drive the public site; the
 * business ones (requests, prospects, clients, quotes, invoices…) come from the Doctrine mapping.
 * No delete: hide (disabled) or unpublish (publishedAt null) instead. Every write is logged. See docs/08-content-api.md.
 * Writes need the Enterprise edition (ContentApiWrites); without it the API is read-only.
 * AI agents connected with OAuth (AgentAccess, module mcp) only reach the resources an admin opened to them.
 */
#[Route(path: '/api/content', name: 'api_content_', format: 'json')]
final class ContentApiController extends AbstractController
{
    private const ID = '[0-9A-Za-z-]{1,36}'; // integers and ULIDs (base 32 or RFC 4122)
    private const PAGE_SIZE = 100;
    private const MAX_PAGE_SIZE = 500;

    private readonly PropertyAccessorInterface $accessor;

    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly ContentResources $resources,
        #[Autowire(service: 'stof_doctrine_extensions.listener.translatable')]
        private readonly TranslatableListener $translatable,
        private readonly ValidatorInterface $validator,
        private readonly LoggerInterface $logger,
        private readonly ServicePages $servicePages,
        private readonly ArticlePages $articlePages,
        private readonly TokenStorageInterface $tokens,
        private readonly ?ContentApiWrites $writes = null,
        private readonly ?AgentAccess $agents = null,
    ) {
        $this->accessor = PropertyAccess::createPropertyAccessor();
    }

    #[Route(path: '', name: 'index', methods: ['GET'])]
    public function index(): JsonResponse
    {
        $resources = [];
        foreach ($this->resources->all() as $name => $resource) {
            if (!$this->agentAllows($name, false)) {
                continue;
            }
            if (!$this->agentAllows($name, true)) {
                $resource['readonly'] = true;
            }
            foreach ($resource['fields'] as $field => $spec) {
                if (isset($spec['class'])) {
                    $resource['fields'][$field]['resource'] = $this->resources->nameOf($spec['class']);
                    unset($resource['fields'][$field]['class']);
                }
            }
            unset($resource['class']);
            $resources[$name] = $resource;
        }

        return $this->json([
            'writable' => $this->writes !== null,
            'edition' => $this->writes?->providedBy() ?? 'Community: read-only (writes need the Enterprise edition)',
            'locales' => ContentResources::LOCALES,
            'defaultLocale' => ContentResources::DEFAULT_LOCALE,
            'resources' => $resources,
        ]);
    }

    /** ?limit=100 (max 500) &offset=0, newest id last. */
    #[Route(path: '/{resource}', name: 'list', methods: ['GET'])]
    public function list(string $resource, Request $request): JsonResponse
    {
        $definition = $this->definition($resource);
        $this->baseLocale();
        $limit = max(1, min(self::MAX_PAGE_SIZE, $request->query->getInt('limit', self::PAGE_SIZE)));
        $offset = max(0, $request->query->getInt('offset'));
        $repository = $this->entityManager->getRepository($definition['class']);
        $items = $repository->findBy([], ['id' => 'ASC'], $limit, $offset);

        return $this->json([
            'total' => $repository->count([]),
            'offset' => $offset,
            'items' => array_map(fn(object $entity) => $this->normalize($definition, $entity), $items),
        ]);
    }

    #[Route(path: '/{resource}/{id}', name: 'show', requirements: ['id' => self::ID], methods: ['GET'])]
    public function show(string $resource, string $id): JsonResponse
    {
        $definition = $this->definition($resource);
        $this->baseLocale();

        return $this->json($this->normalize($definition, $this->find($definition, $id)));
    }

    #[Route(path: '/{resource}', name: 'create', methods: ['POST'])]
    public function create(string $resource, Request $request): JsonResponse
    {
        $definition = $this->definition($resource, write: true);
        $this->baseLocale();

        return $this->write($resource, $definition, new $definition['class'](), $request, true);
    }

    #[Route(path: '/{resource}/{id}', name: 'update', requirements: ['id' => self::ID], methods: ['PATCH'])]
    public function update(string $resource, string $id, Request $request): JsonResponse
    {
        $definition = $this->definition($resource, write: true);
        $this->baseLocale();

        return $this->write($resource, $definition, $this->find($definition, $id), $request, false);
    }

    /** @param array{class: class-string, required: list<string>, fields: array<string, array<string, mixed>>} $definition */
    private function write(string $resource, array $definition, object $entity, Request $request, bool $isNew): JsonResponse
    {
        try {
            $data = $request->toArray();
        } catch (Throwable) {
            return $this->error('The body must be a JSON object.');
        }
        $unknown = array_diff(array_keys($data), array_keys($definition['fields']));
        if ($unknown !== []) {
            return $this->error('Unknown field(s): ' . implode(', ', $unknown) . '.');
        }
        if ($isNew) {
            foreach ($definition['required'] as $field) {
                $value = $data[$field] ?? null;
                if ($value === null || $value === '' || (is_array($value) && ($definition['fields'][$field]['translatable'] ?? false) && trim((string) ($value[ContentResources::DEFAULT_LOCALE] ?? '')) === '')) {
                    return $this->error(sprintf('"%s" is required%s.', $field, ($definition['fields'][$field]['translatable'] ?? false) ? ' (at least in ' . ContentResources::DEFAULT_LOCALE . ')' : ''));
                }
            }
        }

        $translations = [];
        try {
            foreach ($data as $field => $value) {
                $spec = $definition['fields'][$field];
                if ($spec['readonly'] ?? false) {
                    throw new InvalidArgumentException(sprintf('"%s" is read-only.', $field));
                }
                if ($spec['translatable'] ?? false) {
                    if (!is_array($value) || array_is_list($value) || array_diff(array_keys($value), ContentResources::LOCALES) !== []) {
                        throw new InvalidArgumentException(sprintf('"%s" is translated: send {"fr": ..., "en": ..., "ar": ...} (any of them).', $field));
                    }
                    foreach ($value as $locale => $text) {
                        $text = $this->convert($field, $spec, $text);
                        if ($locale === ContentResources::DEFAULT_LOCALE) {
                            $this->accessor->setValue($entity, $field, $text);
                        } else {
                            $translations[] = [$field, $locale, $text];
                        }
                    }
                } else {
                    $this->accessor->setValue($entity, $field, $this->convert($field, $spec, $value));
                }
            }
        } catch (InvalidArgumentException $e) {
            return $this->error($e->getMessage());
        } catch (Throwable $e) {
            return $this->error('Could not set the value: ' . $e->getMessage());
        }

        $violations = $this->validator->validate($entity);
        if (count($violations) > 0) {
            $messages = [];
            foreach ($violations as $violation) {
                $messages[] = $violation->getPropertyPath() . ': ' . $violation->getMessage();
            }

            return $this->error('Invalid data.', $messages, Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        $this->entityManager->persist($entity);
        if ($translations !== []) {
            /** @var TranslationRepository $repository */
            $repository = $this->entityManager->getRepository(Translation::class);
            foreach ($translations as [$field, $locale, $text]) {
                $repository->translate($entity, $field, $locale, $text);
            }
        }
        $this->entityManager->flush();

        $id = self::scalar($this->accessor->getValue($entity, 'id'));
        // Field names only: values may be personal data.
        $this->logger->notice('Content API: {action} {resource} #{id} ({fields})', [
            'action' => $isNew ? 'created' : 'updated',
            'resource' => $resource,
            'id' => $id,
            'fields' => implode(', ', array_keys($data)),
            'user' => $this->getUser()?->getUserIdentifier(),
        ]);

        $this->entityManager->clear();

        return $this->json($this->normalize($definition, $this->find($definition, (string) $id)), $isNew ? Response::HTTP_CREATED : Response::HTTP_OK);
    }

    /** @param array<string, mixed> $spec */
    private function convert(string $field, array $spec, mixed $value): mixed
    {
        $fail = static fn(string $expected) => throw new InvalidArgumentException(sprintf('"%s" must be %s.', $field, $expected));
        if ($value === null) {
            return match ($spec['type']) {
                'bool' => false,
                'refs' => [],
                default => null,
            };
        }
        $length = $spec['length'] ?? 255;

        return match ($spec['type']) {
            'bool' => is_bool($value) ? $value : $fail('true or false'),
            'int' => is_int($value) ? $value : $fail('an integer'),
            'number' => is_int($value) || is_float($value) ? $value : $fail('a number'),
            'string' => is_string($value) && mb_strlen($value) <= $length ? (trim($value) === '' ? null : $value) : $fail("a string of at most $length characters"),
            'text', 'html' => is_string($value) ? (trim($value) === '' ? null : $value) : $fail('a string'),
            'json' => is_array($value) ? $value : $fail('an array or an object'),
            'url' => is_string($value) && (str_starts_with($value, '/') || filter_var($value, FILTER_VALIDATE_URL) && preg_match('#^https?://#', $value)) ? $value : $fail('an http(s) URL or a path starting with /'),
            'enum' => in_array($value, $spec['choices'], true) ? $value : $fail('one of: ' . implode(', ', $spec['choices'])),
            'date', 'datetime' => is_string($value) && ($date = DateTimeImmutable::createFromFormat(DateTimeInterface::ATOM, $value) ?: (preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) ? new DateTimeImmutable($value) : false))
                ? DateTime::createFromImmutable($date)
                : $fail('an ISO 8601 date (2026-11-27 or 2026-11-27T09:00:00+01:00), or null'),
            'ref' => $this->reference($spec['class'], $value) ?? $fail(sprintf('the id of an existing %s', $this->resources->nameOf($spec['class']))),
            'refs' => is_array($value) && array_is_list($value)
                ? array_map(fn($id) => $this->reference($spec['class'], $id) ?? $fail(sprintf('a list of ids of existing %s (unknown: %s)', $this->resources->nameOf($spec['class']), json_encode($id))), $value)
                : $fail('a list of ids'),
            default => $fail('valid'),
        };
    }

    /** @param class-string $class */
    private function reference(string $class, mixed $id): ?object
    {
        if (!is_int($id) && !(is_string($id) && preg_match('/^' . self::ID . '$/', $id))) {
            return null;
        }
        try {
            return $this->entityManager->find($class, $id);
        } catch (Throwable) {
            return null;
        }
    }

    /**
     * @param array{class: class-string, fields: array<string, array<string, mixed>>} $definition
     * @return array<string, mixed>
     */
    private function normalize(array $definition, object $entity): array
    {
        $translated = [];
        if ($entity instanceof Translatable) {
            /** @var TranslationRepository $repository */
            $repository = $this->entityManager->getRepository(Translation::class);
            $translated = $repository->findTranslations($entity);
        }

        $data = ['id' => self::scalar($this->accessor->getValue($entity, 'id'))];
        foreach ($definition['fields'] as $field => $spec) {
            $value = $this->accessor->isReadable($entity, $field) ? $this->accessor->getValue($entity, $field) : null;
            if ($spec['translatable'] ?? false) {
                $value = [ContentResources::DEFAULT_LOCALE => $value];
                foreach (ContentResources::LOCALES as $locale) {
                    if ($locale !== ContentResources::DEFAULT_LOCALE) {
                        $value[$locale] = $translated[$locale][$field] ?? null;
                    }
                }
            } elseif ($value instanceof Collection || ($spec['type'] === 'refs' && is_iterable($value))) {
                $value = array_values(array_map(fn(object $item) => self::scalar($this->accessor->getValue($item, 'id')), [...$value]));
            } elseif (is_object($value) && !$value instanceof DateTimeInterface && !$value instanceof AbstractUid) {
                $value = self::scalar($this->accessor->getValue($value, 'id'));
            } else {
                $value = self::scalar($value);
            }
            $data[$field] = $value;
        }
        if (!isset($definition['fields']['createdAt'])) {
            foreach (['createdAt', 'updatedAt'] as $field) {
                if ($this->accessor->isReadable($entity, $field) && ($date = $this->accessor->getValue($entity, $field)) instanceof DateTimeInterface) {
                    $data[$field] = $date->format(DateTimeInterface::ATOM);
                }
            }
        }
        // Where to check the result on the site (French page; the others are linked from it)
        $url = match (true) {
            $entity instanceof Service && $entity->getTitle() => $this->servicePages->alternates($entity)[ContentResources::DEFAULT_LOCALE] ?? null,
            $entity instanceof Article && $entity->getTitle() => $this->articlePages->alternates($entity)[ContentResources::DEFAULT_LOCALE] ?? null,
            default => false,
        };
        if ($url !== false) {
            $data['url'] = $url;
        }

        return $data;
    }

    private static function scalar(mixed $value): mixed
    {
        return match (true) {
            $value instanceof DateTimeInterface => $value->format(DateTimeInterface::ATOM),
            $value instanceof AbstractUid => $value->toBase32(),
            $value instanceof Stringable => (string) $value,
            default => $value,
        };
    }

    /** CONTENT_API_TOKEN may do everything; an OAuth agent what its permissions allow. */
    private function agentAllows(string $resource, bool $write): bool
    {
        $token = $this->tokens->getToken();
        if ($this->agents === null || $token === null || !$token->hasAttribute(AgentAccess::TOKEN_ATTRIBUTE)) {
            return true;
        }

        return $this->agents->allows((string) $token->getAttribute(AgentAccess::TOKEN_ATTRIBUTE), $resource, $write);
    }

    /** @return ApiResource */
    private function definition(string $resource, bool $write = false): array
    {
        $definition = $this->resources->all()[$resource] ?? throw $this->createNotFoundException(sprintf('Unknown resource "%s".', $resource));
        if (!$this->agentAllows($resource, $write)) {
            throw $this->createAccessDeniedException(sprintf('This AI agent may not %s "%s": an admin opens it in Settings → AI agents.', $write ? 'change' : 'read', $resource));
        }
        if ($write && ($definition['readonly'] ?? false)) {
            throw new \Symfony\Component\HttpKernel\Exception\MethodNotAllowedHttpException(['GET'], sprintf('"%s" is read-only.', $resource));
        }
        if ($write && $this->writes === null) {
            throw $this->createAccessDeniedException('The data API is read-only in the Community edition: writing needs the Enterprise edition. Use the admin to change data.');
        }

        return $definition;
    }

    /** @param array{class: class-string} $definition */
    private function find(array $definition, string $id): object
    {
        return $this->reference($definition['class'], ctype_digit($id) ? (int) $id : $id) ?? throw $this->createNotFoundException('Not found.');
    }

    /** Base columns hold the default language; never let the request locale swap in a translation. */
    private function baseLocale(): void
    {
        $this->translatable->setTranslatableLocale(ContentResources::DEFAULT_LOCALE);
    }

    /** @param list<string> $details */
    private function error(string $message, array $details = [], int $status = Response::HTTP_BAD_REQUEST): JsonResponse
    {
        return $this->json(array_filter(['error' => $message, 'details' => $details]), $status);
    }
}
