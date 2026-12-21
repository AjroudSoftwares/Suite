<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Security\Voter\CalendarVoter;
use App\Service\Calendar;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/** One month of meetings, tasks, invoice due dates and expected deal closes (App\Service\Calendar). */
#[IsGranted(CalendarVoter::ATTRIBUTE)]
final class CalendarController extends AbstractController
{
    #[Route(path: '/admin/calendar', name: 'admin_calendar', methods: ['GET'])]
    public function index(Request $request, Calendar $calendar): Response
    {
        $month = \DateTimeImmutable::createFromFormat('!Y-m', $request->query->getString('month'));
        $month = $month === false ? new \DateTimeImmutable('first day of this month midnight') : $month;
        $mine = $request->query->getBoolean('mine');
        $first = $month->modify('first day of this month');
        // Weeks start on Monday; the grid runs from the Monday before the 1st to the Sunday after the last day.
        $start = $first->modify('-' . ((int) $first->format('N') - 1) . ' days');
        $end = $first->modify('last day of this month');
        $end = $end->modify('+' . (7 - (int) $end->format('N')) . ' days');
        $weeks = [];
        for ($day = $start; $day <= $end; $day = $day->modify('+1 day')) {
            $weeks[intdiv((int) $start->diff($day)->days, 7)][] = $day;
        }

        return $this->render('admin/calendar/index.html.twig', [
            'month' => $first,
            'weeks' => $weeks,
            'days' => $calendar->month($first, $mine),
            'mine' => $mine,
            'previous' => $first->modify('-1 month')->format('Y-m'),
            'next' => $first->modify('+1 month')->format('Y-m'),
        ]);
    }
}
