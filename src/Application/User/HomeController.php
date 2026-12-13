<?php

declare(strict_types=1);

namespace App\Application\User;

use App\Entity\Book\Work\WorkType;
use App\Entity\Facility;
use App\Entity\User;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapQueryParameter;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;

class HomeController extends AbstractController
{
    #[Route('/', name: 'app_home', methods: ['GET'])]
    #[Route('/book', name: 'app_catalogue', methods: ['GET'])]
    public function home(
        EntityManagerInterface $em,
        Catalogue $catalogue,
        CatalogueCovers $coverProvider,
        SavedBooks $savedBooks,
        #[CurrentUser] ?User $member,
        #[MapQueryParameter] string $q = '',
        #[MapQueryParameter(filter: FILTER_VALIDATE_INT, options: ['min_range' => 1])] int $page = 1,
        #[MapQueryParameter(filter: FILTER_VALIDATE_INT, options: ['min_range' => 1])] ?int $category = null,
    ): Response {
        $search = trim(mb_substr($q, 0, 120));
        $selectedCategory = $this->findCategory($em, $category);
        $results = $catalogue->search($search, $selectedCategory, $page);

        $featuredSpaces = $em->createQueryBuilder()
            ->select('MIN(sample.id)')
            ->from(Facility::class, 'sample')
            ->where('sample.deletedAt IS NULL')
            ->andWhere('sample.status = :status')
            ->groupBy('sample.type');

        $spaces = $em->createQueryBuilder()
            ->select('facility.id AS id', 'facility.name AS name', 'facilityType.name AS type', 'facility.capacity AS capacity')
            ->from(Facility::class, 'facility')
            ->join('facility.type', 'facilityType')
            ->where('facility.id IN ('.$featuredSpaces->getDQL().')')
            ->setParameter('status', 'ACTIVE', Types::STRING)
            ->orderBy('facility.name', 'ASC')
            ->addOrderBy('facility.id', 'ASC')
            ->setMaxResults(3)
            ->getQuery()->getArrayResult();

        return $this->render('user/home.html.twig', $results + [
            'covers' => $coverProvider->forEditions(array_column($results['books'], 'id')),
            'savedEditions' => $savedBooks->editionIds($member),
            'search' => $search,
            'categories' => $catalogue->categories(),
            'selectedCategory' => $selectedCategory,
            'spaces' => $spaces,
        ]);
    }

    #[Route('/book/{id}', name: 'app_catalogue_detail', requirements: ['id' => '\d+'], methods: ['GET'])]
    public function book(
        int $id,
        EntityManagerInterface $em,
        Catalogue $catalogue,
        CatalogueCovers $coverProvider,
        SavedBooks $savedBooks,
        #[CurrentUser] ?User $member,
        #[MapQueryParameter] string $q = '',
        #[MapQueryParameter(filter: FILTER_VALIDATE_INT, options: ['min_range' => 1])] int $page = 1,
        #[MapQueryParameter(filter: FILTER_VALIDATE_INT, options: ['min_range' => 1])] ?int $category = null,
    ): Response {
        $book = $catalogue->details($id) ?? throw $this->createNotFoundException('Book not found.');
        $workTypes = $catalogue->typesForEdition($id);
        $selectedCategory = $this->findCategory($em, $category);
        if ($selectedCategory !== null && !array_any($workTypes, static fn (array $type): bool =>
            $type['lft'] >= $selectedCategory->lft && $type['rgt'] <= $selectedCategory->rgt
        )) {
            $selectedCategory = null;
        }

        $search = trim(mb_substr($q, 0, 120));

        return $this->render('user/catalogue/detail.html.twig', [
            'book' => $book,
            'isSaved' => in_array($id, $savedBooks->editionIds($member), true),
            'cover' => $coverProvider->forEditions([$id])[$id] ?? null,
            'isbn' => $coverProvider->isbnsForEditions([$id])[$id] ?? null,
            'authors' => $catalogue->authorsForEdition($id),
            'workTypes' => $workTypes,
            'copyCount' => $catalogue->availableCopiesForEditions([$id])[$id] ?? 0,
            'categories' => $catalogue->categories(),
            'selectedCategory' => $selectedCategory ?? ($workTypes[0] ?? null),
            'returnFilters' => ['q' => $search !== '' ? $search : null, 'page' => $page > 1 ? $page : null, 'category' => $selectedCategory?->id],
            'search' => $search,
        ]);
    }

    private function findCategory(EntityManagerInterface $em, ?int $id): ?WorkType
    {
        return $id === null ? null : ($em->find(WorkType::class, $id) ?? throw $this->createNotFoundException('Category not found.'));
    }
}
