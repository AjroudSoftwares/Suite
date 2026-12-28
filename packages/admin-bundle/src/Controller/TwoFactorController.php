<?php

declare(strict_types=1);

namespace AjroudSoftwares\AdminBundle\Controller;

use AjroudSoftwares\AdminBundle\Config\AdminSettings;
use AjroudSoftwares\AdminBundle\Routing\AdminRouteLoader;
use AjroudSoftwares\AdminBundle\Twig\TemplateResolver;
use AjroudSoftwares\AdminBundle\TwoFactor\Enrolments;
use AjroudSoftwares\AdminBundle\TwoFactor\Entity\Enrolment;
use AjroudSoftwares\AdminBundle\TwoFactor\PendingToken;
use AjroudSoftwares\AdminBundle\TwoFactor\QrCode;
use AjroudSoftwares\AdminBundle\TwoFactor\SecondStep;
use AjroudSoftwares\AdminBundle\TwoFactor\Totp;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;
use Symfony\Component\Security\Csrf\CsrfToken;
use Symfony\Component\Security\Csrf\CsrfTokenManagerInterface;
use Twig\Environment;

/**
 * The second step of one's own login: asking for the code, setting it up, turning it off, new recovery codes.
 *
 * @internal
 */
final readonly class TwoFactorController
{
    public const string CSRF_ID = 'ajroud_admin_two_factor';

    public function __construct(
        private Enrolments $enrolments,
        private SecondStep $step,
        private AdminSettings $settings,
        private TokenStorageInterface $tokens,
        private CsrfTokenManagerInterface $csrf,
        private UrlGeneratorInterface $urls,
        private TemplateResolver $templates,
        private Environment $twig,
        private bool $required,
    ) {
    }

    public function __invoke(Request $request): Response
    {
        $token = $this->tokens->getToken() ?? throw new AccessDeniedException();
        $firewall = $this->step->firewall($request) ?? throw new NotFoundHttpException('This login has no session.');
        $user = $token->getUserIdentifier();
        if ($request->isMethod('POST') && !$this->csrf->isTokenValid(new CsrfToken(self::CSRF_ID, $request->request->getString('_token')))) {
            throw new BadRequestHttpException('Invalid CSRF token.');
        }
        $enrolment = $this->enrolments->find($firewall, $user);
        if ($token instanceof PendingToken) {
            if (!$token->isCurrent()) {
                $this->tokens->setToken(null); // the password changed since it was given

                return $this->redirect($this->urls->generate(AdminRouteLoader::DASHBOARD));
            }
            if ($enrolment !== null) {
                return $this->ask($request, $enrolment);
            }
            if (!$this->required) { // turned off for this user in the meantime
                $this->step->complete($request);

                return $this->redirect($this->step->target($request));
            }
        }

        return $enrolment === null ? $this->setUp($request, $firewall, $user) : $this->manage($request, $enrolment);
    }

    private function ask(Request $request, Enrolment $enrolment): Response
    {
        if ($request->isMethod('POST') && $this->enrolments->accepts($enrolment, $request->request->getString('code'))) {
            $this->step->pass($request, $enrolment);

            return $this->redirect($this->step->target($request));
        }

        return $this->page('ask', ['error' => $this->error($request, $enrolment)]);
    }

    private function setUp(Request $request, string $firewall, string $user): Response
    {
        $secret = $this->step->newSecret($request);
        $code = (string) preg_replace('/\s+/', '', $request->request->getString('code'));
        $used = $request->isMethod('POST') ? Totp::match($secret, $code, time()) : null;
        if ($used !== null) {
            $codes = $this->enrolments->enable($firewall, $user, $secret, $used);
            $enrolment = $this->enrolments->find($firewall, $user);
            \assert($enrolment !== null);
            $this->step->pass($request, $enrolment);

            return $this->page('codes', ['codes' => $codes, 'next' => $this->step->target($request)]);
        }

        return $this->page('set_up', [
            'error' => $request->isMethod('POST') ? 'wrong' : null,
            'secret' => trim(chunk_split($secret, 4, ' ')),
            'qr' => QrCode::svg(Totp::uri($secret, $this->settings->title, $user), 'QR'),
        ]);
    }

    /** Both need a code, so that a session left open is not enough. */
    private function manage(Request $request, Enrolment $enrolment): Response
    {
        $action = $request->request->getString('do');
        if ($request->isMethod('POST') && \in_array($action, ['renew', 'disable'], true) && $this->enrolments->accepts($enrolment, $request->request->getString('code'))) {
            if ($action === 'renew') {
                return $this->page('codes', ['codes' => $this->enrolments->renew($enrolment), 'next' => $this->urls->generate(AdminRouteLoader::TWO_FACTOR)]);
            }
            $this->enrolments->disable($enrolment);

            return $this->redirect($this->urls->generate(AdminRouteLoader::TWO_FACTOR)); // where it can be set up again
        }

        return $this->page('manage', ['error' => $action !== '' ? $this->error($request, $enrolment) : null, 'enrolment' => $enrolment]);
    }

    private function error(Request $request, Enrolment $enrolment): ?string
    {
        return match (true) {
            $this->enrolments->isLocked($enrolment) => 'locked',
            $request->isMethod('POST') => 'wrong',
            default => null,
        };
    }

    /** @param array<string, mixed> $context */
    private function page(string $step, array $context): Response
    {
        $context += ['step' => $step, 'required' => $this->required, 'pending' => $this->tokens->getToken() instanceof PendingToken, 'csrf_id' => self::CSRF_ID];

        return new Response($this->twig->render($this->templates->resolve('two_factor/index.html.twig'), $context), ($context['error'] ?? null) !== null ? Response::HTTP_UNPROCESSABLE_ENTITY : Response::HTTP_OK, [
            'Cache-Control' => 'no-store',
            'X-Frame-Options' => 'DENY',
            'Referrer-Policy' => 'no-referrer',
        ]);
    }

    private function redirect(string $url): RedirectResponse
    {
        return new RedirectResponse($url, headers: ['Cache-Control' => 'no-store']);
    }
}
