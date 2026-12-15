<?php

declare(strict_types=1);

namespace App\Application\User\Facility;

use App\Entity\FacilityType;
use App\Entity\User;
use DateTimeImmutable;
use Doctrine\DBAL\Exception;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

final class FacilityTypeApiController extends AbstractController
{
    #[Route('/api/facilities/types', name: 'api_facility_types', methods: ['GET'], format: 'json')]
    public function types(Request $request, EntityManagerInterface $em): JsonResponse
    {
        if (!$this->getUser() instanceof User) {
            return $this->json(['status' => 'F', 'timestamp' => new DateTimeImmutable()->format(DATE_ATOM)], Response::HTTP_UNAUTHORIZED);
        }

        $requestId = $request->query->all()['requestID'] ?? null;
        if (!is_string($requestId) || preg_match('/\A[A-Za-z0-9_-]{1,64}\z/', $requestId) !== 1) {
            return $this->json(['status' => 'F', 'timestamp' => new DateTimeImmutable()->format(DATE_ATOM)], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        try {
            $types = $em->createQueryBuilder()
                ->select('t.id', 't.name')
                ->from(FacilityType::class, 't')
                ->orderBy('t.name', 'ASC')
                ->addOrderBy('t.id', 'ASC')
                ->getQuery()
                ->getArrayResult();
        } catch (Exception) {
            return $this->json([
                'status' => 'E',
                'requestID' => $requestId,
                'timestamp' => new DateTimeImmutable()->format(DATE_ATOM),
            ], Response::HTTP_SERVICE_UNAVAILABLE);
        }

        return $this->json([
            'status' => 'S',
            'requestID' => $requestId,
            'timestamp' => new DateTimeImmutable()->format(DATE_ATOM),
            'facilityTypes' => $types,
        ]);
    }
}
