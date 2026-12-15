<?php

declare(strict_types=1);

namespace App\Application\User\Borrow;

use App\Application\Admin\Borrow\Service\BorrowService;
use App\Application\Admin\Borrow\Strategy\LateFeeCalculator;
use App\Application\User\CatalogueCovers;
use App\Entity\Book;
use App\Entity\Borrow;
use App\Entity\User;
use App\Repository\BorrowRepository;
use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use DomainException;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;

final class BorrowController extends AbstractController
{
    public function __construct(
        private readonly BorrowService $borrowService,
        private readonly BorrowRepository $borrowRepository,
        private readonly LateFeeCalculator $feeCalculator,
        private readonly EntityManagerInterface $em,
    ) {
    }

    #[Route('/borrows', name: 'app_user_borrows', methods: ['GET'])]
    public function index(#[CurrentUser] ?User $currentUser, CatalogueCovers $coverProvider): Response
    {
        if (!$currentUser instanceof User) {
            return $this->redirectToRoute('app_login');
        }

        $now = new DateTimeImmutable();
        $records = $this->borrowRepository->findHistoryByUser($currentUser);
        $borrows = [];
        $dueSoonCount = 0;
        $overdueCount = 0;
        $dueSoonThreshold = $now->modify('+3 days');

        foreach ($records as $borrow) {
            $active = $borrow->isActive();
            $overdue = $active && $borrow->isOverdue($now);
            $status = $borrow->getStatus($now);
            if ($overdue) {
                ++$overdueCount;
            } elseif ($active && $borrow->dueAt <= $dueSoonThreshold) {
                ++$dueSoonCount;
            }

            $borrows[] = [
                'id' => $borrow->id,
                'bookId' => $borrow->book->id,
                'editionId' => $borrow->book->edition->id,
                'editionIsActive' => $borrow->book->edition->getDeletedAt() === null,
                'title' => $borrow->book->edition->aliasSet->getPrimaryAlias()->name,
                'statusKey' => $status->value,
                'statusLabel' => $status->label(),
                'borrowedAt' => $borrow->borrowedAt,
                'dueAt' => $borrow->dueAt,
                'returnedAt' => $borrow->returnedAt,
                'expectedLateFee' => $this->feeCalculator->calculateExpectedFee($borrow, $now),
                'remainingLateFee' => $this->feeCalculator->calculateRemainingBalance($borrow, $now),
            ];
        }

        $roles = $currentUser->getRoles();
        $role = match (true) {
            in_array(User::ROLE_LECTURER, $roles, true) => 'Lecturer',
            in_array(User::ROLE_STUDENT, $roles, true) => 'Student',
            in_array(User::ROLE_STAFF, $roles, true) => 'Staff',
            in_array(User::ROLE_ADMIN, $roles, true) => 'Administrator',
            default => 'Library member',
        };
        $covers = $coverProvider->forEditions(array_values(array_unique(array_map(
            static fn (array $borrow): int => (int) $borrow['editionId'],
            $borrows,
        ))));
        foreach ($borrows as &$borrow) {
            $borrow['cover'] = $covers[$borrow['editionId']] ?? null;
        }
        unset($borrow);

        return $this->render('user/borrows.html.twig', [
            'user' => $currentUser,
            'roleLabel' => $role,
            'borrows' => $borrows,
            'activeBorrowCount' => $this->borrowRepository->countActiveByUser($currentUser),
            'maxBorrowLimit' => $this->borrowService->getMaxBorrowLimit($currentUser),
            'dueSoonCount' => $dueSoonCount,
            'overdueCount' => $overdueCount,
            'totalUnpaidLateFee' => $this->borrowService->getTotalUnpaidLateFeeForUser($currentUser, $now),
        ]);
    }

    #[Route('/api/borrows/me', name: 'api_borrow_my_history', methods: ['GET'])]
    public function myHistory(
        Request $request,
        #[CurrentUser] ?User $currentUser
    ): JsonResponse {
        $requestId = $request->headers->get('X-Request-ID');
        $timestamp = (new DateTimeImmutable())->format('Y-m-d H:i:s');

        if ($requestId === null || !preg_match('/^[a-zA-Z0-9-]{8,64}$/D', $requestId)) {
            return $this->json([
                'status' => 'F',
                'userDetails' => (object) [],
                'timeStamp' => $timestamp,
                'timestamp' => $timestamp,
                'message' => 'A valid X-Request-ID header is required.',
            ], Response::HTTP_BAD_REQUEST);
        }

        if (!$currentUser instanceof User) {
            return $this->json([
                'status' => 'F',
                'requestID' => $requestId,
                'userDetails' => (object) [],
                'timeStamp' => $timestamp,
                'timestamp' => $timestamp,
                'message' => 'Unauthorized',
            ], Response::HTTP_UNAUTHORIZED);
        }

        return $this->buildHistoryResponse($currentUser, $requestId);
    }

    #[Route('/api/borrows/user/{id}', name: 'api_borrow_user_history', methods: ['GET'])]
    public function userHistory(
        User $user,
        Request $request,
        #[CurrentUser] ?User $currentUser
    ): JsonResponse {
        $requestId = $request->headers->get('X-Request-ID');
        $timestamp = (new DateTimeImmutable())->format('Y-m-d H:i:s');

        if ($requestId === null || !preg_match('/^[a-zA-Z0-9-]{8,64}$/D', $requestId)) {
            return $this->json([
                'status' => 'F',
                'userDetails' => (object) [],
                'timeStamp' => $timestamp,
                'timestamp' => $timestamp,
                'message' => 'A valid X-Request-ID header is required.',
            ], Response::HTTP_BAD_REQUEST);
        }

        if (!$currentUser instanceof User) {
            return $this->json([
                'status' => 'F',
                'requestID' => $requestId,
                'userDetails' => (object) [],
                'timeStamp' => $timestamp,
                'timestamp' => $timestamp,
                'message' => 'Unauthorized',
            ], Response::HTTP_UNAUTHORIZED);
        }

        if (
            $currentUser->id !== $user->id
            && !$this->isGranted('ROLE_ADMIN')
            && !$this->isGranted('ROLE_STAFF')
        ) {
            return $this->json([
                'status' => 'F',
                'requestID' => $requestId,
                'userDetails' => (object) [],
                'timeStamp' => $timestamp,
                'timestamp' => $timestamp,
                'message' => 'Forbidden',
            ], Response::HTTP_FORBIDDEN);
        }

        return $this->buildHistoryResponse($user, $requestId);
    }

    #[Route('/api/borrows', name: 'api_borrow_create', methods: ['POST'])]
    public function create(
        Request $request,
        #[CurrentUser] ?User $currentUser
    ): JsonResponse {
        if (!$currentUser instanceof User) {
            return $this->json([
                'status' => 'F',
                'message' => 'Unauthorized',
            ], Response::HTTP_UNAUTHORIZED);
        }

        $payload = json_decode($request->getContent(), true) ?: [];

        $bookId = isset($payload['bookId'])
            ? (int) $payload['bookId']
            : 0;

        $targetUserId = isset($payload['userId'])
            ? (int) $payload['userId']
            : (int) $currentUser->id;

        if (
            $targetUserId !== $currentUser->id
            && !$this->isGranted('ROLE_ADMIN')
            && !$this->isGranted('ROLE_STAFF')
        ) {
            return $this->json([
                'status' => 'F',
                'message' => 'Forbidden',
            ], Response::HTTP_FORBIDDEN);
        }

        $targetUser = $targetUserId === $currentUser->id
            ? $currentUser
            : $this->em->find(User::class, $targetUserId);

        $book = $this->em->find(Book::class, $bookId);

        if (
            !$targetUser instanceof User
            || !$book instanceof Book
        ) {
            return $this->json([
                'status' => 'F',
                'message' => 'Invalid user or book',
            ], Response::HTTP_BAD_REQUEST);
        }

        try {
            $borrow = $this->borrowService->borrowBook(
                $targetUser,
                $book
            );

            return $this->json([
                'status' => 'S',
                'timestamp' => (new DateTimeImmutable())
                    ->format('Y-m-d H:i:s'),
                'data' => $this->serializeBorrow($borrow),
            ], Response::HTTP_CREATED);
        } catch (DomainException $e) {
            return $this->json([
                'status' => 'F',
                'timestamp' => (new DateTimeImmutable())
                    ->format('Y-m-d H:i:s'),
                'message' => $e->getMessage(),
            ], Response::HTTP_UNPROCESSABLE_ENTITY);
        }
    }

    #[Route('/api/borrows/{id}/extend', name: 'api_borrow_extend', methods: ['POST'])]
    public function extend(
        Borrow $borrow,
        #[CurrentUser] ?User $currentUser
    ): JsonResponse {
        if (!$currentUser instanceof User) {
            return $this->json([
                'status' => 'F',
                'message' => 'Unauthorized',
            ], Response::HTTP_UNAUTHORIZED);
        }

        if (
            !$this->isGranted('ROLE_ADMIN')
            && !$this->isGranted('ROLE_STAFF')
        ) {
            return $this->json([
                'status' => 'F',
                'message' => 'Forbidden: only staff can extend borrows',
            ], Response::HTTP_FORBIDDEN);
        }

        try {
            $extended = $this->borrowService->extendBorrow($borrow);

            return $this->json([
                'status' => 'S',
                'timestamp' => (new DateTimeImmutable())
                    ->format('Y-m-d H:i:s'),
                'data' => $this->serializeBorrow($extended),
            ]);
        } catch (DomainException $e) {
            return $this->json([
                'status' => 'F',
                'timestamp' => (new DateTimeImmutable())
                    ->format('Y-m-d H:i:s'),
                'message' => $e->getMessage(),
            ], Response::HTTP_UNPROCESSABLE_ENTITY);
        }
    }

    #[Route('/api/borrows/{id}/return', name: 'api_borrow_return', methods: ['POST'])]
    public function returnBook(
        Borrow $borrow,
        #[CurrentUser] ?User $currentUser
    ): JsonResponse {
        if (!$currentUser instanceof User) {
            return $this->json([
                'status' => 'F',
                'message' => 'Unauthorized',
            ], Response::HTTP_UNAUTHORIZED);
        }

        if (
            !$this->isGranted('ROLE_ADMIN')
            && !$this->isGranted('ROLE_STAFF')
        ) {
            return $this->json([
                'status' => 'F',
                'message' => 'Forbidden: books must be returned physically to staff',
            ], Response::HTTP_FORBIDDEN);
        }

        try {
            $returned = $this->borrowService->returnBook($borrow);

            return $this->json([
                'status' => 'S',
                'timestamp' => (new DateTimeImmutable())
                    ->format('Y-m-d H:i:s'),
                'data' => $this->serializeBorrow($returned),
            ]);
        } catch (DomainException $e) {
            return $this->json([
                'status' => 'F',
                'timestamp' => (new DateTimeImmutable())
                    ->format('Y-m-d H:i:s'),
                'message' => $e->getMessage(),
            ], Response::HTTP_UNPROCESSABLE_ENTITY);
        }
    }

    private function buildHistoryResponse(User $user, ?string $requestId = null): JsonResponse
    {
        $now = new DateTimeImmutable();
        $records = $this->borrowRepository
            ->findHistoryByUser($user);
        $activeBorrowCount = $this->borrowRepository->countActiveByUser($user);
        $maxBorrowLimit = $this->borrowService->getMaxBorrowLimit($user);
        $totalUnpaidLateFee = $this->borrowService->getTotalUnpaidLateFeeForUser($user, $now);
        $borrows = array_map(
            fn (Borrow $borrow): array => $this->serializeBorrow($borrow, $now),
            $records,
        );
        $timestamp = $now->format('Y-m-d H:i:s');

        return $this->json([
            'status' => 'S',
            'requestID' => $requestId,
            'timeStamp' => $timestamp,
            'timestamp' => $timestamp,
            'userId' => $user->id,
            'activeBorrowCount' => $activeBorrowCount,
            'maxBorrowLimit' => $maxBorrowLimit,
            'totalUnpaidLateFee' => $totalUnpaidLateFee,
            'borrows' => $borrows,
            'userDetails' => [
                'userId' => $user->id,
                'activeBorrowCount' => $activeBorrowCount,
                'maxBorrowLimit' => $maxBorrowLimit,
                'totalUnpaidLateFee' => $totalUnpaidLateFee,
                'borrows' => $borrows,
            ],
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function serializeBorrow(
        Borrow $borrow,
        ?DateTimeImmutable $asOf = null
    ): array {
        $status = $borrow->getStatus($asOf);

        return [
            'id' => $borrow->id,
            'bookId' => $borrow->book->id,
            'borrowedAt' => $borrow->borrowedAt
                ->format('Y-m-d H:i:s'),
            'dueAt' => $borrow->dueAt
                ->format('Y-m-d H:i:s'),
            'returnedAt' => $borrow->returnedAt
                ?->format('Y-m-d H:i:s'),
            'extendedFromId' => $borrow->extendedFrom?->id,
            'extensionCount' => $borrow->getExtensionCount(),
            'status' => $status->value,
            'statusLabel' => $status->label(),
            'daysOverdue' => $borrow->getDaysOverdue($asOf),
            'expectedLateFee' => $this->feeCalculator
                ->calculateExpectedFee($borrow, $asOf),
            'settledLateFee' => $this->feeCalculator
                ->calculateSettledFee($borrow),
            'remainingLateFee' => $this->feeCalculator
                ->calculateRemainingBalance($borrow, $asOf),
        ];
    }
}
