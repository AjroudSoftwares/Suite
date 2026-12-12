<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Entity\Notification;
use App\Repository\NotificationRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/** Notifications hold visitors' requests: administrators only. */
#[IsGranted('ROLE_ADMIN')]
#[Route(path: '/admin')]
class NotificationController extends AbstractController
{
    public const CSRF_TOKEN_ID = 'admin_notifications';

    public function __construct(private readonly NotificationRepository $notifications)
    {
    }

    #[Route(path: '/notifications', name: 'notifications', methods: ['GET'])]
    public function index(): Response
    {
        $response = $this->render('admin/notifications/index.html.twig', ['notifs' => $this->notifications->findLatest()]);
        $this->notifications->markAllRead();

        return $response;
    }

    #[Route(path: '/notifications/{notif}/delete', name: 'delete-notification', requirements: ['notif' => '\d+'], methods: ['POST'])]
    public function deleteNotif(Notification $notif, Request $request, EntityManagerInterface $entityManager): RedirectResponse
    {
        $this->assertValidCsrf($request);
        $entityManager->remove($notif);
        $entityManager->flush();

        return $this->redirectToRoute('notifications');
    }

    #[Route(path: '/notifications/delete/all', name: 'delete-all-notifications', methods: ['POST'])]
    public function deleteAllNotif(Request $request): RedirectResponse
    {
        $this->assertValidCsrf($request);
        $this->notifications->deleteAll();

        return $this->redirectToRoute('notifications');
    }

    private function assertValidCsrf(Request $request): void
    {
        if (!$this->isCsrfTokenValid(self::CSRF_TOKEN_ID, $request->request->getString('_token'))) {
            throw new AccessDeniedHttpException('Invalid CSRF token.');
        }
    }
}
