<?php

declare(strict_types=1);

namespace App\Application\Admin\Booking;

use App\Application\User\Facility\FacilityAvailabilityChart;
use App\Application\User\Facility\FacilityAvailabilityService;
use App\Entity\Booking;
use App\Security\Voter\UserManagementVoter;
use Omines\DataTablesBundle\DataTableFactory;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/admin/booking', requirements: ['id' => '\d+'])]
#[IsGranted(UserManagementVoter::ADMIN_AREA_ACCESS)]
class BookingController extends AbstractController
{
    public function __construct(#[Autowire('%app.timezone%')] private readonly string $timezone)
    {
    }

    #[Route('', name: 'app_admin_bookings', methods: ['GET'])]
    public function index(
        Request $request,
        DataTableFactory $dataTableFactory,
        FacilityAvailabilityService $availability,
        FacilityAvailabilityChart $chart,
    ): Response {
        $table = $dataTableFactory->createFromType(BookingTableType::class)
            ->handleRequest($request);

        if ($table->isCallback()) {
            return $table->getResponse();
        }

        $filters = $this->chartFilters($request);
        if ($request->query->getString('view') === 'records') {
            return $this->render('admin/bookings.html.twig', [
                'datatable' => $table,
                'filters' => $filters,
                'timezoneLabel' => $availability->getTimezoneLabel(),
            ]);
        }

        $day = $filters['date'] === null ? $availability->today() : $availability->parseDate($filters['date']);

        return $this->render('admin/bookings.html.twig', [
            'filters' => $filters,
            'day' => $day,
            'typeId' => $filters['type'],
            'people' => $filters['people'],
            'types' => $chart->types(staff: true),
            'chart' => $day === null ? null : $chart->forDay($day, $filters['type'], $filters['people'], staff: true),
            'timezoneLabel' => $availability->getTimezoneLabel(),
        ]);
    }

    #[Route('/{id}', name: 'app_admin_booking_view', methods: ['GET'])]
    public function view(Booking $booking, Request $request): Response
    {
        return $this->render('admin/booking/view.html.twig', [
            'booking' => $booking,
            'filters' => $this->chartFilters($request),
            'timezone' => $this->timezone,
        ]);
    }

    #[Route('/{id}/cancel', name: 'app_admin_booking_cancel', methods: ['GET', 'POST'])]
    public function cancel(Booking $booking, Request $request, BookingCancellationServices $cancellation): Response
    {
        $filters = $this->chartFilters($request);
        if ($booking->isCancelled()) {
            return $this->redirectToRoute('app_admin_booking_view', ['id' => $booking->id] + $filters, Response::HTTP_SEE_OTHER);
        }

        $form = $this->createFormBuilder(null, [
            'action' => $this->generateUrl('app_admin_booking_cancel', ['id' => $booking->id] + $filters),
            'csrf_token_id' => 'cancel_booking_'.$booking->id,
        ])->getForm();
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            if ($cancellation->cancel($booking)) {
                $this->addFlash('booking_success', 'Booking cancelled.');
            }

            $returnQuery = $filters['date'] === null ? ['view' => 'records'] : $filters;

            return $this->redirectToRoute('app_admin_bookings', $returnQuery, Response::HTTP_SEE_OTHER);
        }

        return $this->render('admin/booking/cancel.html.twig', [
            'booking' => $booking,
            'filters' => $filters,
            'timezone' => $this->timezone,
            'form' => $form,
        ]);
    }

    /** @return array{date: ?string, type: ?int, people: ?int} */
    private function chartFilters(Request $request): array
    {
        $positiveInteger = ['flags' => FILTER_NULL_ON_FAILURE, 'options' => ['min_range' => 1]];

        return [
            'date' => $request->query->getString('date') ?: null,
            'type' => $request->query->filter('type', null, FILTER_VALIDATE_INT, $positiveInteger),
            'people' => $request->query->filter('people', null, FILTER_VALIDATE_INT, $positiveInteger),
        ];
    }
}
