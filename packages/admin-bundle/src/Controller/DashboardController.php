<?php

declare(strict_types=1);

namespace AjroudSoftwares\AdminBundle\Controller;

use AjroudSoftwares\AdminBundle\Config\AdminSettings;
use AjroudSoftwares\AdminBundle\Dashboard\WidgetRenderer;
use AjroudSoftwares\AdminBundle\Menu\MenuBuilder;
use AjroudSoftwares\AdminBundle\Twig\TemplateResolver;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;
use Twig\Environment;

/**
 * The admin home page: a grid of widget placeholders (the app's DashboardInterface), each filled by widget().
 * Users without ajroud_admin.role are sent to the first menu page they may open (an admin with its own role).
 *
 * @internal
 */
final readonly class DashboardController
{
    public function __construct(
        private AdminSettings $settings,
        private AuthorizationCheckerInterface $authorization,
        private TemplateResolver $templates,
        private Environment $twig,
        private WidgetRenderer $widgets,
        private MenuBuilder $menu,
    ) {
    }

    public function __invoke(): Response
    {
        if (!$this->authorization->isGranted($this->settings->role) && ($url = $this->menu->firstLink()) !== null) {
            return new RedirectResponse($url);
        }
        $this->deny();

        return new Response($this->twig->render($this->templates->resolve('dashboard.html.twig'), ['widgets' => $this->widgets->visible()]));
    }

    /** One widget's HTML, loaded by the dashboard page. */
    public function widget(string $name): Response
    {
        $this->deny();
        $html = $this->widgets->render($name) ?? throw new NotFoundHttpException(\sprintf('No dashboard widget "%s".', $name));

        return new Response($html, Response::HTTP_OK, ['Cache-Control' => 'private, no-store']);
    }

    private function deny(): void
    {
        if (!$this->authorization->isGranted($this->settings->role)) {
            throw new AccessDeniedException();
        }
    }
}
