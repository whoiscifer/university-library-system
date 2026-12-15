<?php

declare(strict_types=1);

namespace App\Twig\Components\User\Profile;

use App\Application\User\CatalogueCovers;
use App\Entity\Book;
use App\Entity\User;
use App\Security\Voter\BorrowingHistoryVoter;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;
use Symfony\UX\TwigComponent\Attribute\AsTwigComponent;

/**
 * Books the member has returned. Current loans are on the My Borrows page.
 *
 * @phpstan-type Loan array{id: int, bookId: int, borrowedAt: string, dueAt: string, returnedAt: ?string, extendedFromId: ?int}
 */
#[AsTwigComponent]
final class BorrowingHistory
{
    /** @var list<array{title: string, cover: ?string, borrowedAt: string, dueAt: string, returnedAt: ?string}>|null Latest return first, or null when the Borrow API is unavailable. */
    public ?array $books = null;

    public function __construct(
        private readonly HttpClientInterface $client,
        private readonly UrlGeneratorInterface $urlGenerator,
        private readonly EntityManagerInterface $em,
        private readonly CatalogueCovers $catalogueCovers,
        private readonly Security $security,
        #[Autowire(env: 'API_KEY')]
        private readonly string $apiKey,
    ) {
    }

    public function mount(User $user): void
    {
        // The API key can read anyone's loans, so check the member before using it.
        if (!$this->security->isGranted(BorrowingHistoryVoter::VIEW, $user)) {
            throw new AccessDeniedException();
        }

        $loans = $this->fetchLoans($user);
        $this->books = $loans === null ? null : $this->returnedBooks($loans);
    }

    /** @return array<int, Loan>|null Loans by ID. */
    private function fetchLoans(User $user): ?array
    {
        $requestId = bin2hex(random_bytes(16));
        try {
            $response = $this->client->request('GET', $this->urlGenerator->generate('api_borrow_user_history', ['id' => $user->id], UrlGeneratorInterface::ABSOLUTE_URL), [
                'headers' => [
                    'Accept' => 'application/json',
                    'Authorization' => 'Bearer ' . $this->apiKey,
                    'X-Request-ID' => $requestId,
                ],
                'max_duration' => 5.0,
                'max_redirects' => 0,
            ])->toArray();
        } catch (ExceptionInterface) {
            return null;
        }

        if (($response['status'] ?? null) !== 'S'
            || ($response['requestID'] ?? null) !== $requestId
            || ($response['userId'] ?? null) !== $user->id
            || !is_array($response['borrows'] ?? null)
        ) {
            return null;
        }

        /** @var list<Loan> $loans */
        $loans = $response['borrows'];

        return array_column($loans, null, 'id');
    }

    /**
     * @param array<int, Loan> $loans
     * @return list<array{title: string, cover: ?string, borrowedAt: string, dueAt: string, returnedAt: ?string}>
     */
    private function returnedBooks(array $loans): array
    {
        // Extending a loan closes the old record and opens a new one, so the old record is not a return.
        $extendedIds = array_column($loans, 'extendedFromId');
        $returned = array_filter(
            $loans,
            static fn (array $loan): bool => $loan['returnedAt'] !== null && !in_array($loan['id'], $extendedIds, true),
        );
        usort($returned, static fn (array $a, array $b): int => $b['returnedAt'] <=> $a['returnedAt']);

        $editions = $this->editionsByBook(array_column($returned, 'bookId'));
        $covers = $this->catalogueCovers->forEditions(array_values(array_unique(array_column($editions, 'id'))));

        return array_map(static function (array $loan) use ($loans, $editions, $covers): array {
            // Show the day the book was first borrowed, before any extensions.
            $first = $loan;
            while ($first['extendedFromId'] !== null && isset($loans[$first['extendedFromId']])) {
                $first = $loans[$first['extendedFromId']];
            }
            $edition = $editions[$loan['bookId']] ?? null;

            return [
                'title' => $edition['title'] ?? 'Unknown book',
                'cover' => $edition === null ? null : $covers[$edition['id']] ?? null,
                'borrowedAt' => $first['borrowedAt'],
                'dueAt' => $loan['dueAt'],
                'returnedAt' => $loan['returnedAt'],
            ];
        }, $returned);
    }

    /**
     * @param list<int> $bookIds
     * @return array<int, array{bookId: int, id: int, title: string}>
     */
    private function editionsByBook(array $bookIds): array
    {
        if ($bookIds === []) {
            return [];
        }

        /** @var list<array{bookId: int, id: int, title: string}> $rows */
        $rows = $this->em->createQueryBuilder()
            ->select('book.id AS bookId', 'edition.id AS id', 'bookAlias.name AS title')
            ->from(Book::class, 'book')
            ->join('book.edition', 'edition')
            ->join('edition.aliasSet', 'aliasSet')
            ->join('aliasSet.primary', 'primaryTitle')
            ->join('primaryTitle.alias', 'bookAlias')
            ->where('book.id IN (:bookIds)')
            ->setParameter('bookIds', $bookIds)
            ->getQuery()
            ->getArrayResult();

        return array_column($rows, null, 'bookId');
    }
}
