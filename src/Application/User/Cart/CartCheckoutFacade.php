<?php

declare(strict_types=1);

namespace App\Application\User\Cart;

use App\Application\Admin\Borrow\Service\BorrowService;
use App\Application\User\CartItems;
use App\Entity\Book;
use App\Entity\Borrow;
use App\Entity\User;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Query\Expr\Join;
use DomainException;
use DateTimeImmutable;
use DateTimeZone;

final readonly class CartCheckoutFacade
{
    public function __construct(
        private EntityManagerInterface $em,
        private BorrowService $borrowService,
        private CartItems $cart,
    ) {
    }

    public function checkout(User $member): int
    {
        $editionIds = $this->cart->editionIds();
        if ($editionIds === []) {
            throw new DomainException('Your cart is empty. Add a book before checking out.');
        }

        if (array_intersect([User::ROLE_STUDENT, User::ROLE_LECTURER], $member->getRoles()) === []) {
            throw new DomainException('Only student and lecturer accounts can borrow books.');
        }

        $now = new DateTimeImmutable('now', new DateTimeZone('UTC'));
        if ($member->libraryCard === null || !$member->libraryCard->isValidAt($now)) {
            throw new DomainException('A valid library card is required to borrow books. Please check your account details.');
        }

        $overdueBorrow = $this->em->createQueryBuilder()
            ->select('overdueBorrow.id')
            ->from(Borrow::class, 'overdueBorrow')
            ->where('overdueBorrow.user = :member')
            ->andWhere('overdueBorrow.returnedAt IS NULL')
            ->andWhere('overdueBorrow.dueAt < :now')
            ->setParameter('member', $member->id, Types::INTEGER)
            ->setParameter('now', $now, Types::DATETIME_IMMUTABLE)
            ->setMaxResults(1)
            ->getQuery()->getOneOrNullResult();

        if ($overdueBorrow !== null) {
            throw new DomainException('You have overdue books. Return them before borrowing more books.');
        }

        $availableCopies = $this->em->createQueryBuilder()
            ->select('bookCopy')
            ->from(Book::class, 'bookCopy')
            ->join('bookCopy.edition', 'edition')
            ->leftJoin(Borrow::class, 'activeBorrow', Join::WITH, 'activeBorrow.book = bookCopy AND activeBorrow.returnedAt IS NULL AND activeBorrow.deletedAt IS NULL')
            ->where('edition.id IN (:editionIds)')
            ->andWhere('edition.deletedAt IS NULL AND bookCopy.deletedAt IS NULL')
            ->andWhere('activeBorrow.id IS NULL')
            ->setParameter('editionIds', $editionIds, ArrayParameterType::INTEGER)
            ->orderBy('bookCopy.id', 'ASC')
            ->getQuery()->getResult();

        $copyByEdition = [];
        foreach ($availableCopies as $copy) {
            assert($copy instanceof Book);
            $copyByEdition[$copy->edition->id] ??= $copy;
        }

        $booksToBorrow = [];
        foreach ($editionIds as $editionId) {
            if (!isset($copyByEdition[$editionId])) {
                throw new DomainException('One or more books in your cart are no longer in stock. Remove them and try again.');
            }
            $booksToBorrow[] = $copyByEdition[$editionId];
        }

        $borrows = $this->borrowService->borrowBooks($member, $booksToBorrow);
        $this->cart->clear();

        return count($borrows);
    }
}
