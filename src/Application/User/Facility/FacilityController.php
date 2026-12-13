<?php

declare(strict_types=1);

namespace App\Application\User\Facility;

use App\Entity\Facility;
use Omines\DataTablesBundle\DataTableFactory;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapQueryParameter;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/facility', requirements: ['id' => '\d+'])]
final class FacilityController extends AbstractController
{
    #[Route('', name: 'app_facilities', methods: ['GET'])]
    public function index(
        Request $request,
        DataTableFactory $dataTableFactory,
        FacilityAvailabilityService $availability,
        FacilityAvailabilityChart $chart,
        #[MapQueryParameter] string $view = '',
        #[MapQueryParameter] string $date = '',
        #[MapQueryParameter(filter: FILTER_VALIDATE_INT, flags: FILTER_NULL_ON_FAILURE, options: ['min_range' => 1])] ?int $type = null,
        #[MapQueryParameter(filter: FILTER_VALIDATE_INT, flags: FILTER_NULL_ON_FAILURE, options: ['min_range' => 1])] ?int $people = null,
    ): Response {
        $table = $dataTableFactory->createFromType(FacilityTableType::class)->handleRequest($request);

        if ($table->isCallback()) {
            return $table->getResponse();
        }

        $day = $date === '' ? $availability->today() : $availability->parseDate($date);

        return $this->render('user/facility/index.html.twig', [
            'datatable' => $table,
            'directory' => $view === 'rooms',
            'types' => $chart->types(),
            'typeId' => $type,
            'people' => $people,
            'day' => $day,
            'chart' => $day === null || $view === 'rooms' ? null : $chart->forDay($day, $type, $people),
            'timezoneLabel' => $availability->getTimezoneLabel(),
        ]);
    }

    #[Route('/guidelines', name: 'app_facility_guidelines', methods: ['GET'])]
    public function guidelines(): Response
    {
        return $this->render('user/facility/guidelines.html.twig');
    }

    #[Route('/{id}', name: 'app_facility_view', methods: ['GET'])]
    public function view(Facility $facility): Response
    {
        if ($facility->isDeleted() || $facility->status !== 'ACTIVE') {
            throw $this->createNotFoundException('Facility not found.');
        }

        return $this->render('user/facility/view.html.twig', ['facility' => $facility]);
    }
}
