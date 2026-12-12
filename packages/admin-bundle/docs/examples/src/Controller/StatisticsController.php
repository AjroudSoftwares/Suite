<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\Article;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

// A page of your own inside the admin: under the admin prefix, protected like the admin, with its layout.
// The menu entry comes from AdminMenuListener (route app_admin_statistics).
#[IsGranted('ROLE_ADMIN')]
final class StatisticsController extends AbstractController
{
    #[Route('/admin/statistics', name: 'app_admin_statistics', methods: ['GET'])]
    public function __invoke(EntityManagerInterface $em): Response
    {
        $total = (int) $em->createQuery('SELECT COUNT(a.id) FROM ' . Article::class . ' a')->getSingleScalarResult();

        return $this->render('admin/statistics.html.twig', ['total' => $total]);
    }
}
