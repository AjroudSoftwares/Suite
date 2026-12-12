<?php

declare(strict_types=1);

namespace App\Controller\Admin\Custom;

use App\Service\Log\LogReader;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[IsGranted('ROLE_ADMIN')]
class LogViewerController extends AbstractController
{
    public const PAGE_SIZES = [10, 20, 50];
    private const DEFAULT_PAGE_SIZE = 20;

    #[Route(path: '/admin/logs', name: 'admin_log_viewer', methods: ['GET'])]
    public function index(Request $request, LogReader $reader): Response
    {
        $dates = $reader->availableDates();
        $date = $request->query->getString('date', $dates[0] ?? '');
        if (!in_array($date, $dates, true)) {
            $date = $dates[0] ?? '';
        }

        // Exact level ("ERROR" shows only ERROR entries); empty = all levels.
        $level = strtoupper($request->query->getString('level'));
        if (!in_array($level, LogReader::LEVELS, true)) {
            $level = '';
        }

        $limit = $request->query->getInt('limit', self::DEFAULT_PAGE_SIZE);
        if (!in_array($limit, self::PAGE_SIZES, true)) {
            $limit = self::DEFAULT_PAGE_SIZE;
        }

        $search = trim($request->query->getString('q'));
        $page = max(1, $request->query->getInt('page', 1));

        $result = $date !== ''
            ? $reader->read($date, $level ?: null, $search, $page, $limit)
            : ['entries' => [], 'page' => 1, 'hasNext' => false];

        return $this->render('admin/logs/index.html.twig', [
            'dates' => $dates,
            'levels' => LogReader::LEVELS,
            'pageSizes' => self::PAGE_SIZES,
            'filters' => ['date' => $date, 'level' => $level, 'q' => $search, 'limit' => $limit],
            'result' => $result,
        ]);
    }
}
