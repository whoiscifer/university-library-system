<?php

declare(strict_types=1);

namespace App\Application\User;

use App\Entity\User;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapQueryParameter;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsCsrfTokenValid;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/wishlist')]
#[IsGranted('ROLE_USER')]
final class WishlistController extends AbstractController
{
    #[Route('', name: 'app_wishlist', methods: ['GET'])]
    public function index(#[CurrentUser] User $member, SavedBooks $savedBooks, Catalogue $catalogue, CatalogueCovers $coverProvider): Response
    {
        $books = $catalogue->savedEditions($savedBooks->editionIds($member));

        return $this->render('user/wishlist.html.twig', [
            'books' => $books,
            'covers' => $coverProvider->forEditions(array_column($books, 'id')),
        ]);
    }

    #[Route('/{id}/{action}', name: 'app_wishlist_update', requirements: ['id' => '\d+', 'action' => 'add|remove'], methods: ['POST'])]
    #[IsCsrfTokenValid('wishlist_update', tokenKey: '_csrf_token')]
    public function update(
        int $id,
        string $action,
        #[CurrentUser] User $member,
        SavedBooks $savedBooks,
        #[MapQueryParameter] ?string $from = null,
        #[MapQueryParameter] ?string $q = null,
        #[MapQueryParameter(filter: FILTER_VALIDATE_INT, options: ['min_range' => 1])] ?int $page = null,
        #[MapQueryParameter(filter: FILTER_VALIDATE_INT, options: ['min_range' => 1])] ?int $category = null,
    ): Response {
        if (!$savedBooks->update($member, $id, $action === 'add')) {
            throw $this->createNotFoundException('Book not found.');
        }

        $filters = ['q' => $q, 'page' => $page, 'category' => $category];
        [$route, $parameters] = match ($from) {
            'app_home' => ['app_home', $filters],
            'app_catalogue' => ['app_catalogue', $filters],
            'app_catalogue_detail' => ['app_catalogue_detail', ['id' => $id] + $filters],
            default => $action === 'add' ? ['app_catalogue', []] : ['app_wishlist', []],
        };

        return $this->redirectToRoute($route, $parameters, Response::HTTP_SEE_OTHER);
    }
}
