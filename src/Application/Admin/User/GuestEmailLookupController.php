<?php

declare(strict_types=1);

namespace App\Application\Admin\User;

use App\Entity\User;
use App\Security\GuestEmailServiceToken;
use DateTimeImmutable;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Exception;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Exception\JsonException;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\Validator\ValidatorInterface;

final class GuestEmailLookupController extends AbstractController
{
    #[Route('/api/user-management/guest-emails/check', name: 'api_user_management_guest_emails_check', methods: ['POST'], format: 'json')]
    public function check(
        Request $request,
        ValidatorInterface $validator,
        EntityManagerInterface $em,
    ): JsonResponse {
        $timestamp = new DateTimeImmutable()->format(DATE_ATOM);

        if ($request->getContentTypeFormat() !== 'json') {
            return $this->json(['status' => 'F', 'timestamp' => $timestamp], Response::HTTP_UNSUPPORTED_MEDIA_TYPE);
        }

        try {
            $payload = $request->toArray();
        } catch (JsonException) {
            return $this->json(['status' => 'F', 'timestamp' => $timestamp], Response::HTTP_BAD_REQUEST);
        }

        $requestId = $payload['requestID'] ?? null;
        $emails = $payload['emails'] ?? null;
        if (!is_string($requestId) || preg_match('/\A[A-Za-z0-9_-]{1,64}\z/', $requestId) !== 1
            || !is_array($emails) || !array_is_list($emails) || $emails === [] || count($emails) > 100
            || count($validator->validate($emails, new Assert\All(new Assert\Sequentially([
                new Assert\Type('string'),
                new Assert\NotBlank(),
                new Assert\Length(max: 254),
                new Assert\Email(),
            ])))) > 0
        ) {
            return $this->json(['status' => 'F', 'timestamp' => $timestamp], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        /** @var list<string> $emails */
        $addresses = array_values(array_unique(array_map('strtolower', $emails)));
        try {
            $count = $em->createQueryBuilder()
                ->select('COUNT(DISTINCT attendee.email)')
                ->from(User::class, 'attendee')
                ->where('attendee.email IN (:emails)')
                ->andWhere('attendee.deletedAt IS NULL')
                ->setParameter('emails', $addresses, ArrayParameterType::STRING)
                ->getQuery()
                ->getSingleScalarResult();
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
            'allRegistered' => (int) $count === count($addresses),
        ]);
    }
}
