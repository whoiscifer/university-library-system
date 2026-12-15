<?php

declare(strict_types=1);

namespace App\Twig\Components\User;

use App\Application\Admin\Borrow\GetBorrowUsersBookStatsQuery;
use App\Application\User\Catalogue;
use App\Application\User\CatalogueCovers;
use App\Application\User\SavedBooks;
use App\Entity\Book;
use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Contracts\HttpClient\HttpClientInterface;
use Symfony\UX\TwigComponent\Attribute\AsTwigComponent;

#[AsTwigComponent]
final class PeopleAlsoBorrowed
{
    public int $editionId;
    /** @var array{q: ?string, category: ?int} */
    public array $filters;

    public function __construct(
        private readonly HttpClientInterface    $client,
        private readonly UrlGeneratorInterface  $urlGenerator,
        private readonly EntityManagerInterface $entityManager,
        private readonly CatalogueCovers        $coverProvider,
        private readonly Catalogue              $catalogue,
        private readonly SavedBooks             $savedBooks,
        #[CurrentUser] private readonly ?User   $user,
        #[Autowire(env: 'API_KEY')]
        private readonly string                 $apiKey,
    )
    {
    }

    /**
//     * @return array{id: int, title: string, format: ?string, pages: ?int, authors: string, availableCopies: int, coverUrl: ?string, saved: bool}
     * @return list<array<string, mixed>>
     * @throws \Symfony\Contracts\HttpClient\Exception\ClientExceptionInterface
     * @throws \Symfony\Contracts\HttpClient\Exception\DecodingExceptionInterface
     * @throws \Symfony\Contracts\HttpClient\Exception\RedirectionExceptionInterface
     * @throws \Symfony\Contracts\HttpClient\Exception\ServerExceptionInterface
     * @throws \Symfony\Contracts\HttpClient\Exception\TransportExceptionInterface
     */
    public function getEditions(): array
    {
        $bookIds = $this->entityManager->createQueryBuilder()
            ->select('book.id')
            ->from(Book::class, 'book')
            ->where('book.edition = :editionId')
            ->setParameter('editionId', $this->editionId)
            ->getQuery()
            ->getSingleColumnResult();

        $response = $this->client->request('GET', $this->urlGenerator->generate('api_borrow_user_books_stats', [
            'orderBys' => [GetBorrowUsersBookStatsQuery::ALL_TIME_FAVOURITE_BOOK_COUNT . '-' . GetBorrowUsersBookStatsQuery::DESC]
        ], UrlGeneratorInterface::ABSOLUTE_URL), [
            'headers' => [
                'Accept' => 'application/json',
                'Authorization' => 'Bearer ' . $this->apiKey,
            ],
        ])->toArray();

        // find like minded users
        $likeminded_users = [];
        foreach ($response as $row) {
            if (count($likeminded_users) == 5) {
                break;
            }

            if (in_array($row['all_time_favourite_book']['id'], $bookIds)) {
                $likeminded_users[] = $row['user_id'];
            }
        }

        if (!$likeminded_users) {
            return [];
        }

        $response = $this->client->request('GET', $this->urlGenerator->generate('api_borrow_user_books_stats', [
            'userIds' => $likeminded_users,
            'limit' => 5,
        ], UrlGeneratorInterface::ABSOLUTE_URL), [
            'headers' => [
                'Accept' => 'application/json',
                'Authorization' => 'Bearer ' . $this->apiKey,
            ],
        ])->toArray();

        $alsoReads = [];
        foreach ($response as $user) {
            foreach ($user['recent_borrows'] as $borrow) {
                $alsoReads[] = $borrow['book_id'];
            }
        }
        $alsoReads = array_filter($alsoReads, fn($id) => !in_array($id, $bookIds));
        $alsoReads = array_unique($alsoReads);
        shuffle($alsoReads);

        $editions = $this->entityManager->createQueryBuilder()
            ->from(Book::class, 'bookCopy')
            ->andWhere('bookCopy.deletedAt IS NULL')
            ->andWhere('bookCopy.id IN (:bookIds)')
            ->join('bookCopy.edition', 'edition')
            ->join('edition.aliasSet', 'aliasSet')
            ->join('aliasSet.primary', 'primaryTitle')
            ->join('primaryTitle.alias', 'bookAlias')
            ->leftJoin('edition.format', 'editionFormat')
            ->select('edition.id AS id', 'bookAlias.name AS title', 'editionFormat.label AS format', 'edition.pages AS pages')
            ->setParameter('bookIds', $alsoReads)
            ->getQuery()
            ->getArrayResult();

        $editions = $this->catalogue->withCatalogueMetadata($editions);

        $covers = $this->coverProvider->forEditions(array_map(fn($e) => $e['id'], $editions));
        foreach ($editions as $i => $edition) {
            $editions[$i]['coverUrl'] = $covers[$edition['id']] ?? null;
        }

        $saved = $this->savedBooks->editionIds($this->user);
        foreach ($editions as $i => $edition) {
            $editions[$i]['saved'] = in_array($edition['id'], $saved);
        }

        return $editions;
    }
}
