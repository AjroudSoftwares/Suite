<?php

declare(strict_types=1);

namespace AjroudSoftwares\AdminBundle\Mcp\OAuth;

use AjroudSoftwares\AdminBundle\Config\AdminSettings;
use AjroudSoftwares\AdminBundle\Mcp\AccessLevel;
use AjroudSoftwares\AdminBundle\Mcp\AgentPermissions;
use AjroudSoftwares\AdminBundle\Mcp\McpUrls;
use AjroudSoftwares\AdminBundle\Twig\TemplateResolver;
use Psr\Log\LoggerInterface;
use Symfony\Component\HttpFoundation\InputBag;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;
use Symfony\Component\Security\Csrf\CsrfToken;
use Symfony\Component\Security\Csrf\CsrfTokenManagerInterface;
use Twig\Environment;

/**
 * The page where a person with the admin's role (sent to the login page first if needed) approves an app or not.
 * Nothing is ever sent to an address the app did not declare.
 *
 * @internal
 */
final readonly class ConsentController
{
    public const string CSRF_ID = 'ajroud_admin_mcp_authorize';
    private const array PARAMETERS = ['client_id', 'redirect_uri', 'response_type', 'code_challenge', 'code_challenge_method', 'state', 'scope', 'resource'];

    public function __construct(
        private Clients $clients,
        private Grants $grants,
        private AgentPermissions $permissions,
        private McpUrls $urls,
        private AdminSettings $settings,
        private AuthorizationCheckerInterface $authorization,
        private TokenStorageInterface $tokens,
        private CsrfTokenManagerInterface $csrf,
        private TemplateResolver $templates,
        private Environment $twig,
        private LoggerInterface $logger,
    ) {
    }

    public function __invoke(Request $request): Response
    {
        // First of all: only then may the address of a metadata document make this server send a request.
        if (!$this->authorization->isGranted($this->settings->role)) {
            throw new AccessDeniedException();
        }
        $params = $request->isMethod('POST') ? $request->request : $request->query;
        $redirectUri = $params->getString('redirect_uri');
        try {
            $client = $this->clients->connecting($params->getString('client_id'));
            if (!$client->allowsRedirect($redirectUri)) {
                throw new InvalidClient('The redirect_uri is not one the app declared.');
            }
        } catch (InvalidClient $e) {
            return $this->page('mcp/authorize_error.html.twig', ['reason' => $e->getMessage()], Response::HTTP_BAD_REQUEST);
        }
        $error = $this->error($params);
        if ($error !== null) {
            return $this->back($params, $error);
        }
        if (!$request->isMethod('POST')) {
            return $this->page('mcp/authorize.html.twig', [
                'client' => $client,
                'client_host' => $client->getMetadataUrl() !== null ? parse_url($client->getMetadataUrl(), \PHP_URL_HOST) : null,
                'destination' => RedirectUris::destination($redirectUri),
                'local' => RedirectUris::isLoopback($redirectUri),
                'permissions' => array_filter($this->permissions->table(), static fn (array $row): bool => $row['level'] !== AccessLevel::None),
                'params' => array_filter(array_intersect_key($params->all(), array_flip(self::PARAMETERS)), \is_string(...)),
                'csrf_id' => self::CSRF_ID,
            ]);
        }
        if (!$this->csrf->isTokenValid(new CsrfToken(self::CSRF_ID, $params->getString('_token')))) {
            throw new AccessDeniedException('Invalid CSRF token.');
        }
        if ($params->getString('decision') !== 'approve') {
            return $this->back($params, ['error' => 'access_denied']);
        }
        $user = $this->tokens->getToken()?->getUserIdentifier() ?? throw new AccessDeniedException();
        $code = $this->grants->approve($client, $user, $redirectUri, $params->getString('code_challenge'), $this->urls->endpoint());
        $this->logger->notice('AI apps: {user} connected "{client}".', ['user' => $user, 'client' => $client->getName()]);

        return $this->back($params, ['code' => $code]);
    }

    /**
     * What is wrong with the request, in a form the app gets back.
     *
     * @param InputBag<string>|InputBag<bool|float|int|string> $params
     *
     * @return array<string, string>|null
     */
    private function error(InputBag $params): ?array
    {
        $resource = $params->getString('resource');

        return match (true) {
            $params->getString('response_type') !== 'code' => ['error' => 'unsupported_response_type'],
            $params->getString('code_challenge_method') !== 'S256' || preg_match('/^[A-Za-z0-9_-]{43,128}$/D', $params->getString('code_challenge')) !== 1 => ['error' => 'invalid_request', 'error_description' => 'PKCE with S256 is required.'],
            $resource !== '' && !$this->urls->isEndpoint($resource) => ['error' => 'invalid_target', 'error_description' => \sprintf('This server issues tokens for %s only.', $this->urls->endpoint())],
            default => null,
        };
    }

    /**
     * @param InputBag<string>|InputBag<bool|float|int|string> $params
     * @param array<string, string>                            $answer
     */
    private function back(InputBag $params, array $answer): RedirectResponse
    {
        $uri = $params->getString('redirect_uri');
        $state = $params->getString('state');
        $answer += ($state !== '' ? ['state' => $state] : []) + ['iss' => $this->urls->issuer()];

        return new RedirectResponse($uri . (str_contains($uri, '?') ? '&' : '?') . http_build_query($answer), headers: ['Cache-Control' => 'no-store']);
    }

    /** @param array<string, mixed> $context */
    private function page(string $template, array $context, int $status = Response::HTTP_OK): Response
    {
        return new Response($this->twig->render($this->templates->resolve($template), $context), $status, [
            'Cache-Control' => 'no-store',
            'Content-Security-Policy' => "frame-ancestors 'none'",
            'X-Frame-Options' => 'DENY',
            'Referrer-Policy' => 'no-referrer',
        ]);
    }
}
