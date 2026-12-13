<?php

declare(strict_types=1);

namespace App\Application\User;

use App\Application\User\Cart\CartCheckoutFacade;
use App\Application\Admin\Borrow\Service\BorrowService;
use App\Application\Admin\Borrow\Strategy\LateFeeCalculator;
use App\Entity\User;
use App\Repository\BorrowRepository;
use DateTimeImmutable;
use DomainException;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsCsrfTokenValid;

#[Route('/cart')]
final class CartController extends AbstractController
{
    #[Route('', name: 'app_cart', methods: ['GET'])]
    public function index(
        CartItems $cart,
        Catalogue $catalogue,
        CatalogueCovers $coverProvider,
        BorrowRepository $borrows,
        BorrowService $borrowService,
        #[CurrentUser] ?User $member,
    ): Response
    {
        $editionIds = $cart->editionIds();
        $books = $catalogue->savedEditions($editionIds);
        $isbnByEdition = $coverProvider->isbnsForEditions(array_column($books, 'id'));
        $locationsByEdition = $catalogue->availableLocationsForEditions(array_map('intval', array_column($books, 'id')));
        foreach ($books as &$book) {
            $id = (int) $book['id'];
            $book['isbn'] = $isbnByEdition[$id] ?? null;
            $book['locations'] = $locationsByEdition[$id] ?? [];
        }
        unset($book);

        $visibleIds = array_map('intval', array_column($books, 'id'));
        foreach ($editionIds as $editionId) {
            if (!in_array($editionId, $visibleIds, true)) {
                $cart->update($editionId, false);
            }
        }

        $activeBorrowCount = 0;
        $borrowLimit = 0;
        $availableBorrowSlots = 0;
        $hasActiveOverdue = false;
        $hasUnpaidLateFee = false;
        $unpaidLateFee = '0.00';
        $now = new DateTimeImmutable();
        $hasValidLibraryCard = $member instanceof User && $member->libraryCard !== null && $member->libraryCard->isValidAt($now);
        $canBorrowBooks = $member instanceof User
            && array_intersect([User::ROLE_STUDENT, User::ROLE_LECTURER], $member->getRoles()) !== [];

        if ($member instanceof User && $canBorrowBooks) {
            $activeBorrows = $borrows->findActiveByUser($member);
            $activeBorrowCount = count($activeBorrows);
            foreach ($activeBorrows as $activeBorrow) {
                if ($activeBorrow->isOverdue($now)) {
                    $hasActiveOverdue = true;
                    break;
                }
            }

            $borrowLimit = $borrowService->getMaxBorrowLimit($member);
            $unpaidLateFee = $borrowService->getTotalUnpaidLateFeeForUser($member, $now);
            $hasUnpaidLateFee = LateFeeCalculator::toCents($unpaidLateFee) > 0;
            $availableBorrowSlots = !$hasValidLibraryCard || $hasActiveOverdue || $hasUnpaidLateFee
                ? 0
                : max(0, $borrowLimit - $activeBorrowCount);
        }

        $hasUnavailableCopy = array_any($books, static fn (array $book): bool => $book['availableCopies'] < 1);
        $canCheckout = $member instanceof User
            && !$hasActiveOverdue
            && $hasValidLibraryCard
            && LateFeeCalculator::toCents($unpaidLateFee) === 0
            && !$hasUnavailableCopy
            && count($books) <= $availableBorrowSlots;

        return $this->render('user/cart.html.twig', [
            'books' => $books,
            'covers' => $coverProvider->forEditions(array_column($books, 'id')),
            'activeBorrowCount' => $activeBorrowCount,
            'borrowLimit' => $borrowLimit,
            'availableBorrowSlots' => $availableBorrowSlots,
            'hasActiveOverdue' => $hasActiveOverdue,
            'hasValidLibraryCard' => $hasValidLibraryCard,
            'hasUnpaidLateFee' => $hasUnpaidLateFee,
            'unpaidLateFee' => $unpaidLateFee,
            'hasUnavailableCopy' => $hasUnavailableCopy,
            'canBorrowBooks' => $canBorrowBooks,
            'canCheckout' => $canCheckout,
        ]);
    }

    #[Route('/{id}/{action}', name: 'app_cart_update', requirements: ['id' => '\d+', 'action' => 'add|remove'], methods: ['POST'])]
    #[IsCsrfTokenValid('cart_update', tokenKey: '_csrf_token')]
    public function update(int $id, string $action, CartItems $cart): Response
    {
        if (!$cart->update($id, $action === 'add')) {
            throw $this->createNotFoundException('Book not found.');
        }

        return $this->redirectToRoute('app_cart', status: Response::HTTP_SEE_OTHER);
    }

    #[Route('/checkout', name: 'app_cart_checkout', methods: ['POST'])]
    #[IsCsrfTokenValid('cart_checkout', tokenKey: '_csrf_token')]
    public function checkout(#[CurrentUser] ?User $member, CartCheckoutFacade $checkout): Response
    {
        if (!$member instanceof User) {
            return $this->redirectToRoute('app_login');
        }

        try {
            $borrowedCount = $checkout->checkout($member);
        } catch (DomainException $exception) {
            $this->addFlash('warning', $exception->getMessage());

            return $this->redirectToRoute('app_cart', status: Response::HTTP_SEE_OTHER);
        }

        $this->addFlash('success', sprintf('%d %s added to your borrows.', $borrowedCount, $borrowedCount === 1 ? 'book was' : 'books were'));

        return $this->redirectToRoute('app_user_borrows', status: Response::HTTP_SEE_OTHER);
    }
}
