<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\Book;
use App\Entity\Borrow;
use App\Entity\User;
use DateTimeImmutable;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\Persistence\ManagerRegistry;

/** @extends ServiceEntityRepository<Borrow> */
class BorrowRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Borrow::class);
    }

    public function countActiveByUser(User $user): int
    {
        return (int) $this->createQueryBuilder('b')->select('COUNT(b.id)')
            ->where('b.user = :user')->andWhere('b.returnedAt IS NULL')
            ->setParameter('user', $user->id, Types::INTEGER)->getQuery()->getSingleScalarResult();
    }

    public function findActiveByBook(Book $book): ?Borrow
    {
        /** @var ?Borrow */
        return $this->createQueryBuilder('b')->where('b.book = :book')
            ->andWhere('b.returnedAt IS NULL')->setParameter('book', $book->id, Types::INTEGER)
            ->setMaxResults(1)->getQuery()->getOneOrNullResult();
    }

    /** @return list<Borrow> */
    public function findActiveByUser(User $user): array
    {
        $qb = $this->createQueryBuilder('b')
            ->where('b.user = :user')
            ->andWhere('b.returnedAt IS NULL')
            ->setParameter('user', $user
                ->id, Types::INTEGER)
            ->orderBy('b.dueAt', 'ASC');
        /** @var list<Borrow> */
        return $qb->getQuery()->getResult();
    }

    /** @return list<Borrow> */
    public function findPendingRemindersDueBefore(DateTimeImmutable $threshold, DateTimeImmutable $now, ?User $user = null): array
    {
        $qb = $this->createQueryBuilder('b')
            ->where('b.returnedAt IS NULL')
            ->andWhere('b.pendingReminderSentAt IS NULL')
            ->andWhere('b.dueAt > :now')
            ->andWhere('b.dueAt <= :threshold')
            ->setParameter('now', $now, Types::DATETIME_IMMUTABLE)
            ->setParameter('threshold', $threshold, Types::DATETIME_IMMUTABLE)
            ->orderBy('b.dueAt', 'ASC');
        if ($user !== null) {
            $qb->andWhere('b.user = :user')->setParameter('user', $user->id, Types::INTEGER);
        }
        /** @var list<Borrow> */
        return $qb->getQuery()->getResult();
    }

    /** @return list<Borrow> */
    public function findOverdue(DateTimeImmutable $now): array
    {
        $qb = $this->createQueryBuilder('b')
            ->where('b.returnedAt IS NULL')
            ->andWhere('b.dueAt < :now')
            ->setParameter('now', $now, Types::DATETIME_IMMUTABLE)
            ->orderBy('b.dueAt', 'ASC');
        /** @var list<Borrow> */
        return $qb->getQuery()->getResult();
    }

    /** @return list<Borrow> */
    public function findHistoryByUser(User $user): array
    {
        $qb = $this->createQueryBuilder('b')
            ->leftJoin('b.book', 'bk')
            ->addSelect('bk')
            ->leftJoin('b.lateFees', 'lf')
            ->addSelect('lf')
            ->where('b.user = :user')
            ->setParameter('user', $user
                ->id, Types::INTEGER)
            ->orderBy('b.createdAt', 'DESC')
            ->addOrderBy('b.id', 'DESC');
        /** @var list<Borrow> */
        return $qb->getQuery()->getResult();
    }

    /** @return list<Borrow> */
    public function findPotentiallyUnpaidOverdueByUser(User $user, DateTimeImmutable $now): array
    {
        $qb = $this->createQueryBuilder('b')
            ->leftJoin('b.lateFees', 'lf')
            ->addSelect('lf')
            ->where('b.user = :user')
            ->andWhere('(b.returnedAt IS NOT NULL AND b.returnedAt > b.dueAt) OR (b.returnedAt IS NULL AND b.dueAt < :now)')
            ->setParameter('user', $user
                ->id, Types::INTEGER)
            ->setParameter('now', $now, Types::DATETIME_IMMUTABLE);
        /** @var list<Borrow> */
        return $qb->getQuery()->getResult();
    }

    /** @return list<Borrow> */
    public function findOverdueNeedingReminder(DateTimeImmutable $now, DateTimeImmutable $cooldownCutoff, ?User $user = null): array
    {
        $qb = $this->createQueryBuilder('b')
            ->leftJoin('b.user', 'u')
            ->addSelect('u')
            ->leftJoin('b.book', 'bk')
            ->addSelect('bk')
            ->where('b.returnedAt IS NULL')
            ->andWhere('b.dueAt < :now')
            ->andWhere('b.lastOverdueReminderSentAt IS NULL OR b.lastOverdueReminderSentAt <= :cutoff')
            ->setParameter('now', $now, Types::DATETIME_IMMUTABLE)
            ->setParameter('cutoff', $cooldownCutoff, Types::DATETIME_IMMUTABLE)
            ->orderBy('b.dueAt', 'ASC');
        if ($user !== null) {
            $qb->andWhere('b.user = :user')->setParameter('user', $user->id, Types::INTEGER);
        }
        /** @var list<Borrow> */
        return $qb->getQuery()->getResult();
    }
}
