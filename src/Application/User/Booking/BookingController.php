<?php

declare(strict_types=1);

namespace App\Application\User\Booking;

use App\Application\Admin\Booking\BookingCancellationServices;
use App\Application\User\Facility\FacilityAvailabilityChart;
use App\Application\User\Facility\FacilityAvailabilityService;
use App\Entity\Booking;
use App\Entity\Facility;
use App\Entity\User;
use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use Omines\DataTablesBundle\DataTableFactory;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Form\Extension\Core\Type\EmailType;
use Symfony\Component\Form\Extension\Core\Type\FormType;
use Symfony\Component\Form\Extension\Core\Type\TimeType;
use Symfony\Component\Form\FormError;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapQueryParameter;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Component\Validator\Constraints\Email;
use Symfony\Component\Validator\Constraints\Length;
use Symfony\Component\Validator\Constraints\NotBlank;

#[IsGranted('IS_AUTHENTICATED_FULLY')]
final class BookingController extends AbstractController
{
    public function __construct(
        private readonly FacilityAvailabilityService $availability,
        private readonly BookingCreationService $bookingCreation,
        private readonly EntityManagerInterface $em,
        #[Autowire('%app.timezone%')] private readonly string $timezone,
    ) {
    }

    #[Route('/facility/history', name: 'app_booking_history', methods: ['GET'])]
    public function history(
        #[CurrentUser] User $user,
        Request $request,
        DataTableFactory $dataTableFactory,
        FacilityAvailabilityChart $chart,
        #[MapQueryParameter] string $tab = 'active',
    ): Response {
        $history = $tab === 'history';
        $table = $dataTableFactory->createFromType(BookingTableType::class, [
            'ownerId' => $user->id,
            'history' => $history,
        ])
            ->handleRequest($request);

        if ($table->isCallback()) {
            return $table->getResponse();
        }

        return $this->render('user/booking/index.html.twig', [
            'datatable' => $table,
            'history' => $history,
            'types' => $chart->types(),
            'timezoneLabel' => $this->availability->getTimezoneLabel(),
        ]);
    }

    #[Route('/booking/{id}', name: 'app_booking_view', requirements: ['id' => '\d+'], methods: ['GET'])]
    public function view(int $id, #[CurrentUser] User $user): Response
    {
        $booking = $this->em->getRepository(Booking::class)->findOneBy(['id' => $id, 'user' => $user])
            ?? throw $this->createNotFoundException('Booking not found.');

        return $this->render('user/booking/view.html.twig', [
            'booking' => $booking,
            'timezone' => $this->timezone,
            'timezoneLabel' => $this->availability->getTimezoneLabel(),
        ]);
    }

    #[Route('/booking/{id}/cancel', name: 'app_booking_cancel', requirements: ['id' => '\d+'], methods: ['GET', 'POST'])]
    public function cancel(int $id, #[CurrentUser] User $user, Request $request, BookingCancellationServices $cancellation): Response
    {
        $booking = $this->em->getRepository(Booking::class)->findOneBy(['id' => $id, 'user' => $user])
            ?? throw $this->createNotFoundException('Booking not found.');

        if ($booking->isCancelled()) {
            return $this->redirectToRoute('app_booking_view', ['id' => $id], Response::HTTP_SEE_OTHER);
        }

        $form = $this->createFormBuilder(null, ['csrf_token_id' => 'cancel_user_booking_'.$id])->getForm();
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            if ($cancellation->cancel($booking)) {
                $this->addFlash('user_booking_cancelled', 'Booking cancelled.');
            }

            return $this->redirectToRoute('app_booking_view', ['id' => $id], Response::HTTP_SEE_OTHER);
        }

        return $this->render('user/booking/cancel.html.twig', [
            'booking' => $booking,
            'timezone' => $this->timezone,
            'timezoneLabel' => $this->availability->getTimezoneLabel(),
            'form' => $form,
        ]);
    }

    #[Route('/booking/{id}/create', name: 'app_booking', requirements: ['id' => '\d+'], methods: ['GET', 'POST'])]
    public function create(
        Facility $facility,
        #[CurrentUser] User $user,
        Request $request,
        #[MapQueryParameter] string $date = '',
        #[MapQueryParameter] string $start = '',
        #[MapQueryParameter] string $end = '',
        #[MapQueryParameter] string $from = '',
        #[MapQueryParameter(filter: FILTER_VALIDATE_INT, flags: FILTER_NULL_ON_FAILURE, options: ['min_range' => 1])] ?int $type = null,
        #[MapQueryParameter(filter: FILTER_VALIDATE_INT, flags: FILTER_NULL_ON_FAILURE, options: ['min_range' => 1])] ?int $people = null,
    ): Response {
        if ($facility->isDeleted() || $facility->status !== 'ACTIVE') {
            throw $this->createNotFoundException('Facility not found.');
        }

        $day = $this->availability->parseDate($date);
        if ($day === null) {
            throw new BadRequestHttpException('Select a valid booking date.');
        }

        $timeOptions = [
            'widget' => 'single_text',
            'input' => 'datetime_immutable',
            'reference_date' => $day,
            'model_timezone' => $day->getTimezone()->getName(),
            'view_timezone' => $day->getTimezone()->getName(),
            'constraints' => [new NotBlank()],
        ];
        $initialTimes = null;
        if ($request->isMethod('GET') && preg_match('/^(?:[01]\d|2[0-3]):[0-5]\d$/D', $start)
            && preg_match('/^(?:[01]\d|2[0-3]):[0-5]\d$/D', $end) && $start < $end) {
            $initialTimes = [
                'startAt' => new DateTimeImmutable($date.' '.$start, $day->getTimezone()),
                'endAt' => new DateTimeImmutable($date.' '.$end, $day->getTimezone()),
            ];
        }
        $fromChart = $from === 'chart';
        $chartFilters = ['date' => $date, 'type' => $type, 'people' => $people];
        $returnRoute = $fromChart ? 'app_facilities' : 'app_facility_view';
        $returnParameters = $fromChart ? $chartFilters : ['id' => $facility->id, 'date' => $date];
        $formParameters = ['id' => $facility->id, 'date' => $date];
        if ($fromChart) {
            $formParameters += ['from' => 'chart'] + $chartFilters;
        }

        $builder = $this->createFormBuilder($initialTimes, [
            'action' => $this->generateUrl('app_booking', $formParameters),
            'csrf_token_id' => 'create_booking_'.$facility->id.'_'.$date,
        ])
            ->add('startAt', TimeType::class, ['label' => 'Start time'] + $timeOptions)
            ->add('endAt', TimeType::class, ['label' => 'End time'] + $timeOptions);

        $attendeeCount = $this->bookingCreation->requiredAttendeeCount($facility);
        if ($attendeeCount > 0) {
            $attendees = $builder->create('attendeeEmails', FormType::class, ['label' => false]);
            for ($number = 1; $number <= $attendeeCount; ++$number) {
                $attendees->add('guest'.$number, EmailType::class, [
                    'label' => 'Guest '.$number.' email',
                    'constraints' => [new NotBlank(), new Email(), new Length(max: 254)],
                ]);
            }
            $builder->add($attendees);
        }

        $form = $builder->getForm();
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $startAt = $form->get('startAt')->getData();
            $endAt = $form->get('endAt')->getData();
            assert($startAt instanceof DateTimeImmutable && $endAt instanceof DateTimeImmutable);
            /** @var array<string, string> $attendees */
            $attendees = $form->has('attendeeEmails') ? $form->get('attendeeEmails')->getData() : [];
            $result = $this->bookingCreation->create($facility, $user, $startAt, $endAt, array_values($attendees));

            if (!is_string($result)) {
                $this->addFlash('user_booking_success', 'Booking confirmed.');

                return $this->redirectToRoute($returnRoute, $returnParameters, Response::HTTP_SEE_OTHER);
            }

            $form->addError(new FormError($result));
        }

        return $this->render('user/booking/create.html.twig', [
            'facility' => $facility,
            'day' => $day,
            'timezoneLabel' => $this->availability->getTimezoneLabel(),
            'attendeeCount' => $attendeeCount,
            'returnUrl' => $this->generateUrl($returnRoute, $returnParameters),
            'fromChart' => $fromChart,
            'form' => $form,
        ]);
    }
}
