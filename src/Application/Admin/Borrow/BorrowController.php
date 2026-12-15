<?php

declare(strict_types=1);

namespace App\Application\Admin\Borrow;

use App\Application\Admin\Borrow\Service\BorrowReminderService;
use App\Application\Admin\Borrow\Service\BorrowService;
use App\Application\Admin\Borrow\Strategy\LateFeeCalculator;
use App\Entity\Book;
use App\Entity\Borrow;
use App\Entity\User;
use App\Repository\BorrowRepository;
use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Query\ResultSetMapping;
use DomainException;
use Omines\DataTablesBundle\DataTableFactory;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapQueryString;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;

final class BorrowController extends AbstractController
{
    public function __construct(
        private readonly BorrowService $borrowService,
        private readonly LateFeeCalculator $feeCalculator,
    ) {
    }

    private function canManage(): bool
    {
        return $this->isGranted('ROLE_ADMIN')
            || $this->isGranted('ROLE_STAFF');
    }

    private function eligible(User $user): bool
    {
        return (bool) array_intersect(
            [User::ROLE_STUDENT, User::ROLE_LECTURER],
            $user->getRoles()
        );
    }

    #[Route(
        '/admin/borrows',
        name: 'app_admin_borrows',
        methods: ['GET']
    )]
    public function index(
        Request $request,
        DataTableFactory $dataTableFactory,
        EntityManagerInterface $em
    ): Response {
        if (!$this->canManage()) {
            throw $this->createAccessDeniedException();
        }

        $filters = [
            'role' => $request->query->getString('role'),
            'status' => $request->query->getString('status'),
            'fee' => $request->query->getString('fee'),
            'from' => $request->query->getString('from'),
            'to' => $request->query->getString('to'),
        ];
        $matchingIds = null;
        if (array_filter($filters) !== []) {
            $matchingIds = [];
            $now = new DateTimeImmutable();
            $records = $em->createQueryBuilder()
                ->select('b, u')
                ->from(Borrow::class, 'b')
                ->join('b.user', 'u')
                ->getQuery()->toIterable();
            foreach ($records as $borrow) {
                $role = in_array(User::ROLE_LECTURER, $borrow->user->getRoles(), true)
                    ? 'lecturer' : (in_array(User::ROLE_STUDENT, $borrow->user->getRoles(), true) ? 'student' : 'other');
                $date = $borrow->borrowedAt->format('Y-m-d');
                if (($filters['role'] !== '' && $filters['role'] !== $role)
                    || ($filters['status'] !== '' && $filters['status'] !== $borrow->getStatus($now)->value)
                    || ($filters['from'] !== '' && $date < $filters['from'])
                    || ($filters['to'] !== '' && $date > $filters['to'])) {
                    continue;
                }
                if ($filters['fee'] !== '') {
                    $expected = LateFeeCalculator::toCents($this->feeCalculator->calculateExpectedFee($borrow, $now));
                    $remaining = LateFeeCalculator::toCents($this->feeCalculator->calculateRemainingBalance($borrow, $now));
                    $fee = $remaining > 0 ? 'unpaid' : ($expected > 0 ? 'settled' : 'none');
                    if ($filters['fee'] !== $fee) {
                        continue;
                    }
                }
                $matchingIds[] = (int) $borrow->id;
            }
        }

        $table = $dataTableFactory
            ->createFromType(BorrowTableType::class, ['matchingIds' => $matchingIds])
            ->handleRequest($request);

        if ($table->isCallback()) {
            return $table->getResponse();
        }

        return $this->render(
            '@Admin/borrow/index.html.twig',
            ['datatable' => $table, 'filters' => $filters]
        );
    }

    #[Route(
        '/api/borrows/users/stats',
        name: 'api_borrow_user_books_stats',
        methods: ['GET']
    )]
    public function GetBorrowUsersBookStats(
        EntityManagerInterface $em,
        #[MapQueryString] GetBorrowUsersBookStatsQuery $dto,
    ): JsonResponse {
        if (!$this->canManage()) {
            return $this->json([
                'status' => 'F',
                'message' => 'Forbidden',
            ], 403);
        }

        /**
         * Example query
        select user_id,
               recent_borrows,
               recent_borrow_count,
               all_time_borrow_count,
               percentage_borrower,
               recent_favourite_book,
               all_time_favourite_book
        from (select borrow.user_id,
                     group_concat(json_object(
                         'book_id', borrow.book_id,
                         'duration', timediff(coalesce(returned_at, current_timestamp), created_at),
                         'is_extended', borrow.extended_from_id IS NOT NULL
                                  ))                                                                  "recent_borrows",
                     count(*)                                                                         "recent_borrow_count",
                     (select count(*)
                      from borrow user_borrow
                      where user_borrow.user_id = borrow.user_id)                                     "all_time_borrow_count",
                     count(*) /
                     (select count(*) from borrow where created_at between :startRange and :endRange) "percentage_borrower",
                     (select json_object('id', book_id, 'count', count(*))
                      from borrow favourite_borrow
                      where favourite_borrow.user_id = borrow.user_id
                      group by user_id, book_id
                      order by count(*) desc, book_id
                      limit 1)                                                                        "all_time_favourite_book",
                     (select json_object('id', book_id, 'count', count(*))
                      from borrow favourite_borrow
                      where favourite_borrow.user_id = borrow.user_id
                and created_at between :startRange and :endRange
                      group by user_id, book_id
                      order by count(*) desc, book_id
                      limit 1)                                                                        "recent_favourite_book"
              from borrow
              where created_at between :startRange and :endRange
              group by borrow.user_id) t
        where user_id in (:userIds)
        order by json_value(recent_favourite_book, '$.count')
        limit :limit;
         */

        $rsm = new ResultSetMapping();
        $rsm->addScalarResult('user_id', 'user_id', 'integer');
        $rsm->addScalarResult('recent_borrows', 'recent_borrows');
        $rsm->addScalarResult('recent_borrow_count', 'recent_borrow_count', 'integer');
        $rsm->addScalarResult('all_time_borrow_count', 'all_time_borrow_count', 'integer');
        $rsm->addScalarResult('percentage_borrower', 'percentage_borrower', 'float');
        $rsm->addScalarResult('recent_favourite_book', 'recent_favourite_book');
        $rsm->addScalarResult('all_time_favourite_book', 'all_time_favourite_book');

        $dateFilter = $dto->GetTimeRangeClause('created_at');
        $userIdsFilter = $dto->GetUserIdClause('user_id');
        $orderBys = $dto->GetOrderByClauses();

        $query = <<<'EOD'
        select user_id, recent_borrows, recent_borrow_count, all_time_borrow_count, percentage_borrower, recent_favourite_book, all_time_favourite_book
        from (
        select borrow.user_id,
               group_concat(json_object(
                       'book_id', borrow.book_id,
                       'duration', timediff(coalesce(returned_at, current_timestamp), created_at),
                       'is_extended', borrow.extended_from_id IS NOT NULL
               )) "recent_borrows",
               count(*) "recent_borrow_count",
               (select count(*) from borrow user_borrow where user_borrow.user_id = borrow.user_id) "all_time_borrow_count",
        EOD;
        $query .= 'count(*) / (select count(*) from borrow' . ($dateFilter != null ? ' where ' . $dateFilter : '') . ') "percentage_borrower",' . "\n";
        $query .= '(select json_object(\'id\', book_id, \'count\', count(*)) from borrow favourite_borrow where favourite_borrow.user_id = borrow.user_id group by user_id, book_id order by count(*) desc, book_id limit 1) "all_time_favourite_book",' . "\n";
        $query .= '(select json_object(\'id\', book_id, \'count\', count(*)) from borrow favourite_borrow where favourite_borrow.user_id = borrow.user_id' . ($dateFilter != null ? ' and ' . $dateFilter  : '') . ' group by user_id, book_id order by count(*) desc, book_id limit 1) "recent_favourite_book"' . "\n";
        $query .= 'from borrow' . "\n";
        if ($dateFilter != null) $query .= 'where ' . $dateFilter . "\n";
        $query .= 'group by borrow.user_id) t' . "\n";
        if ($userIdsFilter != null) $query .= 'where ' . $userIdsFilter . "\n";
        if ($orderBys != null) $query .= 'order by ' . $orderBys . "\n";
        if ($dto->limit != null) $query .= 'limit :limit';
        $query .= ';';

        $qb = $em->createNativeQuery($query, $rsm);
        if ($dto->startRange != null) $qb->setParameter(':startRange', $dto->startRange, DateTimeImmutable::class);
        if ($dto->endRange != null) $qb->setParameter(':endRange', $dto->endRange, DateTimeImmutable::class);
        if ($dto->userIds != null) $qb->setParameter(':userIds', $dto->userIds);
        if ($dto->limit != null) $qb->setParameter(':limit', $dto->limit);

        $results = $qb->getResult();
        foreach ($results as $i => $result) {
            $results[$i]['recent_borrows'] = json_decode('[' . $result['recent_borrows'] . ']', associative: true);
            $results[$i]['recent_favourite_book'] = json_decode($result['recent_favourite_book'], associative: true);
            $results[$i]['all_time_favourite_book'] = json_decode($result['all_time_favourite_book'], associative: true);
        }

        return $this->json($results);
    }

    #[Route(
        '/api/borrows/members',
        name: 'api_borrow_members',
        methods: ['GET']
    )]
    public function members(
        Request $request,
        EntityManagerInterface $em,
        BorrowRepository $repository
    ): JsonResponse {
        if (!$this->canManage()) {
            return $this->json([
                'status' => 'F',
                'message' => 'Forbidden',
            ], 403);
        }

        $q = trim($request->query->getString('q'));

        $qb = $em->createQueryBuilder()
            ->select('u')
            ->from(User::class, 'u')
            ->where('u.deletedAt IS NULL')
            ->orderBy('u.id', 'ASC');

        if ($q !== '') {
            $qb->andWhere(
                ctype_digit($q)
                    ? '(u.id = :id OR LOWER(u.username) LIKE :q OR LOWER(u.email) LIKE :q)'
                    : '(LOWER(u.username) LIKE :q OR LOWER(u.email) LIKE :q)'
            )->setParameter(
                'q',
                '%'.mb_strtolower($q).'%'
            );

            if (ctype_digit($q)) {
                $qb->setParameter('id', (int) $q);
            }
        }

        // Roles are stored as an array; filter in PHP
        // for database portability.
        $items = [];
        $offset = max(0, $request->query->getInt('offset'));
        $eligibleCount = 0;

        foreach ($qb->getQuery()->toIterable() as $user) {
            if (!$this->eligible($user)) {
                continue;
            }

            if ($eligibleCount++ < $offset) {
                continue;
            }

            if (count($items) === 20) {
                return $this->json([
                    'status' => 'S',
                    'data' => $items,
                    'more' => true,
                ]);
            }

            $limit = $this->borrowService
                ->getMaxBorrowLimit($user);

            $active = $repository
                ->countActiveByUser($user);

            $items[] = [
                'id' => $user->id,
                'username' => $user->username,
                'email' => $user->email,
                'role' => in_array(
                    User::ROLE_LECTURER,
                    $user->getRoles(),
                    true
                ) ? 'Lecturer' : 'Student',
                'active' => $active,
                'limit' => $limit,
                'remaining' => max(0, $limit - $active),
                'unpaid' => $this->borrowService
                    ->getTotalUnpaidLateFeeForUser($user),
            ];
        }

        return $this->json([
            'status' => 'S',
            'data' => $items,
            'more' => false,
        ]);
    }

    #[Route(
        '/api/borrows/batch',
        name: 'api_borrow_batch',
        methods: ['POST']
    )]
    public function batch(
        Request $request,
        EntityManagerInterface $em
    ): JsonResponse {
        if (!$this->canManage()) {
            return $this->json([
                'status' => 'F',
                'message' => 'Forbidden',
            ], 403);
        }

        if (!$this->isCsrfTokenValid(
            'borrow_batch',
            $request->headers->get('X-CSRF-Token', '')
        )) {
            return $this->json([
                'status' => 'F',
                'message' => 'Invalid security token. Refresh the page.',
            ], 403);
        }

        $payload = json_decode($request->getContent(), true);

        $userId = $payload['userId'] ?? null;
        $ids = $payload['bookIds'] ?? null;

        if (
            !is_int($userId)
            || $userId < 1
            || !is_array($ids)
            || !array_is_list($ids)
            || count($ids) < 1
            || count($ids) > 10
        ) {
            return $this->json([
                'status' => 'F',
                'message' => 'Select a member and 1 to 10 books.',
            ], 422);
        }

        foreach ($ids as $id) {
            if (!is_int($id) || $id < 1) {
                return $this->json([
                    'status' => 'F',
                    'message' => 'Invalid book ID.',
                ], 422);
            }
        }

        if (count(array_unique($ids)) !== count($ids)) {
            return $this->json([
                'status' => 'F',
                'message' => 'Duplicate books.',
            ], 422);
        }

        $user = $em->find(User::class, $userId);

        if (
            !$user
            || $user->getDeletedAt() !== null
            || !$this->eligible($user)
        ) {
            return $this->json([
                'status' => 'F',
                'message' => 'Select an eligible student or lecturer.',
            ], 422);
        }

        $books = [];

        foreach ($ids as $id) {
            $book = $em->find(Book::class, $id);

            if (!$book || $book->getDeletedAt() !== null) {
                return $this->json([
                    'status' => 'F',
                    'message' => sprintf(
                        'Book #%d not found.',
                        $id
                    ),
                ], 422);
            }

            $books[] = $book;
        }

        try {
            $records = $this->borrowService
                ->borrowBooks($user, $books);

            return $this->json([
                'status' => 'S',
                'data' => [
                    'count' => count($records),
                    'borrows' => array_map(
                        static fn (Borrow $b) => [
                            'id' => $b->id,
                            'bookId' => $b->book->id,
                            'dueAt' => $b->dueAt->format(
                                'Y-m-d H:i:s'
                            ),
                        ],
                        $records
                    ),
                ],
            ], 201);
        } catch (DomainException $e) {
            return $this->json([
                'status' => 'F',
                'message' => $e->getMessage(),
            ], 422);
        }
    }

    #[Route(
        '/api/borrows/reminders/run',
        name: 'api_borrow_run_reminders',
        methods: ['POST']
    )]
    public function runReminders(
        Request $request,
        EntityManagerInterface $em,
        BorrowReminderService $reminderService
    ): JsonResponse {
        if (!$this->canManage() || !$this->isCsrfTokenValid('borrow_reminders', $request->headers->get('X-CSRF-Token', ''))) {
            return $this->json(['status' => 'F', 'message' => 'Forbidden or invalid security token.'], 403);
        }
        $payload = json_decode($request->getContent(), true);
        $scope = $payload['scope'] ?? null;
        $type = $payload['type'] ?? null;
        if (!in_array($scope, ['all', 'specific'], true) || !in_array($type, ['both', 'pending', 'overdue'], true)) {
            return $this->json(['status' => 'F', 'message' => 'Invalid reminder options.'], 422);
        }
        $user = null;
        if ($scope === 'specific') {
            $id = $payload['userId'] ?? null;
            if (!is_int($id) || $id < 1) {
                return $this->json(['status' => 'F', 'message' => 'Select a member.'], 422);
            }
            $user = $em->find(User::class, $id);
            if (!$user instanceof User || $user->getDeletedAt() !== null || !$this->eligible($user)) {
                return $this->json(['status' => 'F', 'message' => 'Member not found.'], 422);
            }
        }
        return $this->json(['status' => 'S', 'data' => $reminderService->sendSelectedReminders($user, $type)]);
    }

    #[Route(
        '/api/borrows/{id}/late-fees',
        name: 'api_borrow_late_fee',
        methods: ['POST']
    )]
    public function addLateFee(
        Borrow $borrow,
        Request $request,
        #[CurrentUser] ?User $currentUser
    ): JsonResponse {
        if (!$currentUser instanceof User) {
            return $this->json([
                'status' => 'F',
                'message' => 'Unauthorized',
            ], 401);
        }

        if (!$this->canManage()) {
            return $this->json([
                'status' => 'F',
                'message' => 'Forbidden',
            ], 403);
        }

        $payload = json_decode(
            $request->getContent(),
            true
        ) ?: [];

        $action = (string) ($payload['action'] ?? 'pay');

        if (!in_array($action, ['pay', 'waive'], true)) {
            return $this->json(['status' => 'F', 'message' => 'Invalid fee action.'], 422);
        }
        $confirmed = ($payload['returnConfirmed'] ?? false) === true;

        $reason = (string) (
            $payload['reason']
            ?? (
        $action === 'waive'
            ? 'Waived by staff'
            : 'Late fee payment'
        )
        );

        try {
            $entry = $action === 'waive'
                ? $this->borrowService->waiveRemainingLateFee(
                    $borrow,
                    $reason,
                    returnConfirmed: $confirmed
                )
                : $this->borrowService->recordLateFeeEntry(
                    $borrow,
                    (string) ($payload['amount'] ?? '0.00'),
                    $reason,
                    returnConfirmed: $confirmed
                );

            return $this->json([
                'status' => 'S',
                'timestamp' => (new DateTimeImmutable())
                    ->format('Y-m-d H:i:s'),
                'data' => [
                    'lateFeeId' => $entry?->id,
                    'amount' => $entry->amount ?? '0.00',
                    'reason' => $entry?->reason,
                    'borrow' => $this->serializeBorrow($borrow),
                ],
            ], 201);
        } catch (DomainException $e) {
            return $this->json([
                'status' => 'F',
                'timestamp' => (new DateTimeImmutable())
                    ->format('Y-m-d H:i:s'),
                'message' => $e->getMessage(),
            ], 422);
        }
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
