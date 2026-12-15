<?php

declare(strict_types=1);

namespace App\Application\User;

use App\Application\User\Cart\CartCheckoutFacade;
use App\Entity\User;
use DateTimeImmutable;
use DateTimeZone;
use DomainException;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsCsrfTokenValid;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

#[Route('/cart')]
final class CartController extends AbstractController
{
    #[Route('', name: 'app_cart', methods: ['GET'])]
    public function index(
        Request $request,
        CartItems $cart,
        Catalogue $catalogue,
        CatalogueCovers $coverProvider,
        HttpClientInterface $httpClient,
        #[Autowire(env: 'API_KEY')] string $apiKey,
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

        $borrowData = $member instanceof User && array_intersect([User::ROLE_STUDENT, User::ROLE_LECTURER], $member->getRoles()) !== []
            ? $this->requestBorrowSummary($member, $request, $httpClient, $apiKey)
            : null;
        $activeBorrowCount = $borrowData['activeBorrowCount'] ?? 0;
        $borrowLimit = $borrowData['maxBorrowLimit'] ?? 0;
        $availableBorrowSlots = 0;
        $hasActiveOverdue = $borrowData['hasActiveOverdue'] ?? false;
        $hasUnpaidLateFee = $borrowData !== null && (float) $borrowData['totalUnpaidLateFee'] > 0;
        $unpaidLateFee = $borrowData['totalUnpaidLateFee'] ?? '0.00';
        $now = new DateTimeImmutable('now', new DateTimeZone('UTC'));
        $hasValidLibraryCard = $member instanceof User && $member->libraryCard !== null && $member->libraryCard->isValidAt($now);
        $canBorrowBooks = $member instanceof User
            && array_intersect([User::ROLE_STUDENT, User::ROLE_LECTURER], $member->getRoles()) !== [];

        if ($member instanceof User && $canBorrowBooks && $borrowData !== null) {
            $availableBorrowSlots = !$hasValidLibraryCard || $hasActiveOverdue || $hasUnpaidLateFee
                ? 0
                : max(0, $borrowLimit - $activeBorrowCount);
        }

        $hasUnavailableCopy = array_any($books, static fn (array $book): bool => $book['availableCopies'] < 1);
        $canCheckout = $member instanceof User
            && $canBorrowBooks
            && $hasValidLibraryCard
            && !$hasUnavailableCopy
            && ($borrowData === null || (
                !$hasActiveOverdue
                && !$hasUnpaidLateFee
                && count($books) <= $availableBorrowSlots
            ));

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
            'borrowServiceUnavailable' => $member instanceof User && $canBorrowBooks && $borrowData === null,
        ]);
    }

    /** @return array{activeBorrowCount: int, maxBorrowLimit: int, totalUnpaidLateFee: string, hasActiveOverdue: bool}|null */
    private function requestBorrowSummary(
        User $member,
        Request $request,
        HttpClientInterface $httpClient,
        string $apiKey,
    ): ?array
    {
        $requestId = bin2hex(random_bytes(16));
        $headers = [
            'Accept' => 'application/json',
            'X-Request-ID' => $requestId,
            'Authorization' => 'Bearer '.$apiKey,
        ];

        if ($member->id !== null) {
            $borrowData = $this->fetchBorrowSummary(
                $httpClient,
                'http://php/api/borrows/user/'.$member->id,
                $headers,
                $requestId,
            );
            if ($borrowData !== null) {
                return $borrowData;
            }
        }

        // Keep checkout available if the internal API key request cannot be completed.
        $requestId = bin2hex(random_bytes(16));
        $headers['X-Request-ID'] = $requestId;
        unset($headers['Authorization']);
        if ($request->hasSession()) {
            $session = $request->getSession();
            $sessionCookieName = $session->getName();
            $sessionCookie = $request->cookies->get($sessionCookieName);
            if (is_string($sessionCookie) && $sessionCookie !== '') {
                $headers['Cookie'] = $sessionCookieName.'='.$sessionCookie;
            }
            // Release the session lock before the internal HTTP request reads this session.
            $session->save();
        }

        return $this->fetchBorrowSummary($httpClient, 'http://php/api/borrows/me', $headers, $requestId);
    }

    /** @param array<string, string> $headers
     *  @return array{activeBorrowCount: int, maxBorrowLimit: int, totalUnpaidLateFee: string, hasActiveOverdue: bool}|null
     */
    private function fetchBorrowSummary(
        HttpClientInterface $httpClient,
        string $url,
        array $headers,
        string $requestId,
    ): ?array {
        try {
            $response = $httpClient->request('GET', $url, [
                'headers' => $headers,
                'timeout' => 2,
                'max_redirects' => 0,
            ]);

            if ($response->getStatusCode() !== Response::HTTP_OK) {
                return null;
            }

            $data = $response->toArray(false);
        } catch (ExceptionInterface) {
            return null;
        }

        if (($data['status'] ?? null) !== 'S'
            || ($data['requestID'] ?? null) !== $requestId
            || !is_string($data['timeStamp'] ?? null)
            || !is_array($data['userDetails'] ?? null)
        ) {
            return null;
        }

        $userDetails = $data['userDetails'];
        $activeBorrowCount = filter_var($userDetails['activeBorrowCount'] ?? null, FILTER_VALIDATE_INT);
        $maxBorrowLimit = filter_var($userDetails['maxBorrowLimit'] ?? null, FILTER_VALIDATE_INT);
        $totalUnpaidLateFee = $userDetails['totalUnpaidLateFee'] ?? null;
        $borrows = $userDetails['borrows'] ?? null;
        if ($activeBorrowCount === false || $maxBorrowLimit === false || !is_string($totalUnpaidLateFee) || !is_numeric($totalUnpaidLateFee) || !is_array($borrows)) {
            return null;
        }

        return [
            'activeBorrowCount' => $activeBorrowCount,
            'maxBorrowLimit' => $maxBorrowLimit,
            'totalUnpaidLateFee' => $totalUnpaidLateFee,
            'hasActiveOverdue' => array_any($borrows, static fn (mixed $borrow): bool =>
                is_array($borrow) && ($borrow['status'] ?? null) === 'overdue'
            ),
        ];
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
