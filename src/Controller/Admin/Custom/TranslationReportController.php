<?php

declare(strict_types=1);

namespace App\Controller\Admin\Custom;

use App\Service\TranslationReport;
use AjroudSoftwares\AdminBundle\Routing\AdminUrls;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/** Content missing a language, with a link to fix it (opened directly in that language). */
#[IsGranted('ROLE_ADMIN')]
final class TranslationReportController extends AbstractController
{
    #[Route(path: '/admin/translations', name: 'admin_translation_report', methods: ['GET'])]
    public function index(TranslationReport $report, AdminUrls $urls): Response
    {
        $rows = [];
        $totals = [];
        foreach ($report->missing() as $row) {
            foreach (array_keys($row['missing']) as $locale) {
                $totals[$locale] = ($totals[$locale] ?? 0) + 1;
            }
            $rows[] = $row + [
                'type' => substr((string) strrchr($row['class'], '\\'), 1),
                'edit' => $this->editUrl($urls, [[$row['class'], $row['id']], ...$row['parents']]),
            ];
        }
        ksort($totals);

        return $this->render('admin/translations/index.html.twig', ['rows' => $rows, 'totals' => $totals]);
    }

    /**
     * The item's own edit page, or its parent's when it has no admin (a button is edited in its announcement).
     *
     * @param list<array{class-string, int}> $candidates
     */
    private function editUrl(AdminUrls $urls, array $candidates): ?string
    {
        foreach ($candidates as [$class, $id]) {
            $url = $urls->forRecord($class, 'edit', $id);
            if ($url !== null) {
                return $url;
            }
        }

        return null;
    }
}
