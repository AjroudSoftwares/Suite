<?php

declare(strict_types=1);

namespace AjroudSoftwares\AdminBundle\Mcp\Apps;

use AjroudSoftwares\AdminBundle\Config\Action;
use AjroudSoftwares\AdminBundle\Config\AdminSettings;
use AjroudSoftwares\AdminBundle\Mcp\AccessLevel;
use AjroudSoftwares\AdminBundle\Mcp\AgentPermissions;
use AjroudSoftwares\AdminBundle\Mcp\AppsSection;
use AjroudSoftwares\AdminBundle\Change\Entity\HeldChange;
use AjroudSoftwares\AdminBundle\Mcp\Entity\AgentGrant;
use AjroudSoftwares\AdminBundle\Mcp\McpRouteLoader;
use AjroudSoftwares\AdminBundle\Mcp\McpUrls;
use AjroudSoftwares\AdminBundle\Mcp\Migrated;
use AjroudSoftwares\AdminBundle\Change\HeldChanges;
use AjroudSoftwares\AdminBundle\Mcp\Server\ActivityLog;
use AjroudSoftwares\AdminBundle\Resource\ResourceRegistry;
use AjroudSoftwares\AdminBundle\Twig\TemplateResolver;
use Doctrine\DBAL\Exception\DriverException;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\Session\FlashBagAwareSessionInterface;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;
use Symfony\Component\Security\Csrf\CsrfToken;
use Symfony\Component\Security\Csrf\CsrfTokenManagerInterface;
use Symfony\Contracts\Translation\TranslatorInterface;
use Twig\Environment;

/**
 * The "AI apps" page: address to connect to, permissions, connected apps, changes waiting, latest calls.
 *
 * @internal
 */
final readonly class AppsController
{
    public const string CSRF_ID = 'ajroud_admin_mcp_apps';

    /** @param iterable<AppsSection> $sections */
    public function __construct(
        private AgentPermissions $permissions,
        private HeldChanges $held,
        private ActivityLog $log,
        private McpUrls $mcp,
        private ResourceRegistry $registry,
        private EntityManagerInterface $manager,
        private AdminSettings $settings,
        private AuthorizationCheckerInterface $authorization,
        private TokenStorageInterface $tokens,
        private CsrfTokenManagerInterface $csrf,
        private UrlGeneratorInterface $urls,
        private TranslatorInterface $translator,
        private TemplateResolver $templates,
        private Environment $twig,
        private LoggerInterface $logger,
        private iterable $sections,
    ) {
    }

    public function index(): Response
    {
        $this->deny();
        try {
            $grants = $this->manager->getRepository(AgentGrant::class)->findBy([], ['createdAt' => 'DESC'], 50);
            $data = ['ready' => true, 'changes' => array_map($this->change(...), $this->held->latest(50)), 'calls' => $this->log->latest(50)];
        } catch (DriverException $e) {
            if (!Migrated::isMissing($e)) {
                throw $e;
            }
            $grants = [];
            $data = ['ready' => false, 'changes' => [], 'calls' => []];
        }
        $permissions = $this->permissions->table();

        return new Response($this->twig->render($this->templates->resolve('mcp/apps.html.twig'), $data + [
            'url' => $this->mcp->endpoint(),
            'grants' => array_values(array_filter($grants, static fn (AgentGrant $grant): bool => $grant->getStatus() !== 'pending')),
            'permissions' => $permissions,
            // "Drafts" is a column only when at least one line can have it.
            'levels' => array_values(array_filter(AccessLevel::cases(), static fn (AccessLevel $level): bool => array_any($permissions, static fn (array $row): bool => \in_array($level, $row['levels'], true)))),
            'sections' => array_filter(array_map(static fn (AppsSection $section): string => $section->render(), [...$this->sections])),
            'csrf_id' => self::CSRF_ID,
        ]));
    }

    public function permissions(Request $request): Response
    {
        $this->assertPost($request);
        $levels = array_filter($request->request->all('access'), static fn (mixed $level, int|string $name): bool => \is_string($level) && \is_string($name), \ARRAY_FILTER_USE_BOTH);
        /** @var array<string, string> $levels */
        $this->permissions->save($levels);
        $this->logger->notice('AI apps: {user} changed the permissions.', ['user' => $this->user()]);

        return $this->back($request, 'mcp.flash.saved');
    }

    public function revoke(Request $request, int $id): Response
    {
        $this->assertPost($request);
        $grant = $this->manager->find(AgentGrant::class, $id);
        if ($grant !== null) {
            $grant->revoke();
            $this->manager->flush();
            $this->logger->notice('AI apps: {user} revoked the connection of "{client}".', ['user' => $this->user(), 'client' => $grant->getClient()->getName()]);
        }

        return $this->back($request, 'mcp.flash.revoked');
    }

    public function discard(Request $request, int $id): Response
    {
        $this->assertPost($request);
        if ($this->held->remove($id)) {
            $this->logger->notice('AI apps: {user} discarded the proposed change {id}.', ['user' => $this->user(), 'id' => $id]);
        }

        return $this->back($request, 'mcp.flash.discarded');
    }

    /** @return array{change: HeldChange, url: ?string} */
    private function change(HeldChange $change): array
    {
        $metadata = $this->registry->all()[$change->admin] ?? null;
        $parameters = [HeldChanges::PARAMETER => $change->getId()] + ($change->record !== null ? ['id' => $change->record] : []);

        return ['change' => $change, 'url' => $metadata !== null ? $this->urls->generate($metadata->routeName($change->record === null ? Action::New : Action::Edit), $parameters) : null];
    }

    private function assertPost(Request $request): void
    {
        $this->deny();
        if (!$this->csrf->isTokenValid(new CsrfToken(self::CSRF_ID, $request->request->getString('_token')))) {
            throw new AccessDeniedException('Invalid CSRF token.');
        }
    }

    private function deny(): void
    {
        if (!$this->authorization->isGranted($this->settings->role)) {
            throw new AccessDeniedException();
        }
    }

    private function user(): string
    {
        return $this->tokens->getToken()?->getUserIdentifier() ?? '';
    }

    private function back(Request $request, string $message): RedirectResponse
    {
        $session = $request->hasSession() ? $request->getSession() : null;
        if ($session instanceof FlashBagAwareSessionInterface) {
            $session->getFlashBag()->add('success', $this->translator->trans($message, [], 'AjroudAdmin'));
        }

        return new RedirectResponse($this->urls->generate(McpRouteLoader::APPS));
    }
}
