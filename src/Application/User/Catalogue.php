<?php

declare(strict_types=1);

namespace App\Application\User;

use App\Entity\Book;
use App\Entity\Book\Edition;
use App\Entity\Book\Edition\EditionWork;
use App\Entity\Borrow;
use App\Entity\Book\Work\WorkType;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Query;
use Doctrine\ORM\Query\Expr\Join;
use Doctrine\ORM\QueryBuilder;

final readonly class Catalogue
{
    private const int PAGE_SIZE = 10;

    public function __construct(private EntityManagerInterface $em)
    {
    }

    /** @return array{books: list<array{id: int, title: string, format: ?string, pages: ?int, authors: string, availableCopies: int}>, total: int, page: int, lastPage: int} */
    public function search(string $search, ?WorkType $category, int $page): array
    {
        $query = $this->bookTitles()
            ->select('edition.id AS id', 'bookAlias.name AS title', 'editionFormat.label AS format', 'edition.pages AS pages');

        if ($search !== '') {
            $query->andWhere("bookAlias.name LIKE :title ESCAPE '!'")
                ->setParameter('title', '%'.strtr($search, ['!' => '!!', '%' => '!%', '_' => '!_']).'%', Types::STRING);
        }

        if ($category !== null) {
            $matches = $this->em->createQueryBuilder()
                ->select('1')
                ->from(EditionWork::class, 'classification')
                ->join('classification.work', 'classifiedWork')
                ->join('classifiedWork.type', 'workType')
                ->where('classification.edition = edition.id')
                ->andWhere('classifiedWork.deletedAt IS NULL')
                ->andWhere('workType.lft >= :categoryLeft AND workType.rgt <= :categoryRight');
            $query->andWhere('EXISTS ('.$matches->getDQL().')')
                ->setParameter('categoryLeft', $category->lft, Types::INTEGER)
                ->setParameter('categoryRight', $category->rgt, Types::INTEGER);
        }

        $total = (int) (clone $query)->select('COUNT(edition.id)')->getQuery()->getSingleScalarResult();
        $lastPage = max(1, (int) ceil($total / self::PAGE_SIZE));
        $page = min($page, $lastPage);
        $books = $query->orderBy('bookAlias.name', 'ASC')
            ->addOrderBy('edition.id', 'ASC')
            ->setFirstResult(($page - 1) * self::PAGE_SIZE)
            ->setMaxResults(self::PAGE_SIZE)
            ->getQuery()->getArrayResult();

        $books = $this->withCatalogueMetadata($books);

        return ['books' => $books, 'total' => $total, 'page' => $page, 'lastPage' => $lastPage];
    }

    /** @return array<int, list<array{id: int, label: string, lft: int, rgt: int, parentId: ?int}>> */
    public function categories(): array
    {
        $rows = $this->stockedEditions()
            ->select('DISTINCT category.id AS id', 'category.label AS label', 'category.lft AS lft', 'category.rgt AS rgt', 'IDENTITY(category.parent) AS parentId')
            ->join('edition.works', 'classification')
            ->join('classification.work', 'classifiedWork')
            ->join('classifiedWork.type', 'usedType')
            ->join(WorkType::class, 'category', Join::WITH, 'usedType.lft >= category.lft AND usedType.rgt <= category.rgt')
            ->andWhere('classifiedWork.deletedAt IS NULL')
            ->orderBy('category.lft', 'ASC')
            ->getQuery()->getArrayResult();

        $tree = [];
        foreach ($rows as $row) {
            $tree[$row['parentId'] ?? 0][] = $row;
        }

        return $tree;
    }

    /** @return array{id: int, title: string, disambiguation: ?string, description: ?string, releaseDate: ?\DateTimeImmutable, publisher: ?string, format: ?string, pages: ?int}|null */
    public function details(int $id): ?array
    {
        return $this->bookTitles()
            ->select('edition.id AS id', 'bookAlias.name AS title', 'edition.disambiguation AS disambiguation', 'edition.description AS description', 'edition.releaseDate AS releaseDate', 'publisherAlias.name AS publisher', 'editionFormat.label AS format', 'edition.pages AS pages')
            ->leftJoin('edition.publisher', 'bookPublisher')
            ->leftJoin('bookPublisher.aliasSet', 'publisherAliases')
            ->leftJoin('publisherAliases.primary', 'primaryPublisher')
            ->leftJoin('primaryPublisher.alias', 'publisherAlias')
            ->andWhere('edition.id = :id')
            ->setParameter('id', $id, Types::INTEGER)
            ->getQuery()->getOneOrNullResult(Query::HYDRATE_ARRAY);
    }

    /**
     * @param list<int> $ids
     *
     * @return list<array{id: int, title: string, format: ?string, authors: string, availableCopies: int}>
     */
    public function savedEditions(array $ids): array
    {
        if ($ids === []) {
            return [];
        }

        $books = $this->bookTitles()
            ->select('edition.id AS id', 'bookAlias.name AS title', 'editionFormat.label AS format')
            ->andWhere('edition.id IN (:ids)')
            ->setParameter('ids', $ids, ArrayParameterType::INTEGER)
            ->orderBy('bookAlias.name', 'ASC')
            ->addOrderBy('edition.id', 'ASC')
            ->getQuery()->getArrayResult();

        return $this->withCatalogueMetadata($books);
    }

    /** @param list<int> $editionIds
     *  @return array<int, int>
     */
    public function availableCopiesForEditions(array $editionIds): array
    {
        if ($editionIds === []) {
            return [];
        }

        $rows = $this->em->createQueryBuilder()
            ->select('edition.id AS editionId', 'COUNT(DISTINCT bookCopy.id) AS availableCopies')
            ->from(Book::class, 'bookCopy')
            ->join('bookCopy.edition', 'edition')
            ->leftJoin(Borrow::class, 'activeBorrow', Join::WITH, 'activeBorrow.book = bookCopy AND activeBorrow.returnedAt IS NULL AND activeBorrow.deletedAt IS NULL')
            ->where('edition.id IN (:editionIds)')
            ->andWhere('edition.deletedAt IS NULL AND bookCopy.deletedAt IS NULL')
            ->andWhere('activeBorrow.id IS NULL')
            ->setParameter('editionIds', $editionIds, ArrayParameterType::INTEGER)
            ->groupBy('edition.id')
            ->getQuery()->getArrayResult();

        $counts = [];
        foreach ($rows as $row) {
            $counts[(int) $row['editionId']] = (int) $row['availableCopies'];
        }

        return $counts;
    }

    /** @param list<int> $editionIds
     *  @return array<int, list<string>>
     */
    public function availableLocationsForEditions(array $editionIds): array
    {
        if ($editionIds === []) {
            return [];
        }

        $rows = $this->em->createQueryBuilder()
            ->select('edition.id AS editionId', 'bookCopy.shelfLocation AS location')
            ->from(Book::class, 'bookCopy')
            ->join('bookCopy.edition', 'edition')
            ->leftJoin(Borrow::class, 'activeBorrow', Join::WITH, 'activeBorrow.book = bookCopy AND activeBorrow.returnedAt IS NULL AND activeBorrow.deletedAt IS NULL')
            ->where('edition.id IN (:editionIds)')
            ->andWhere('edition.deletedAt IS NULL AND bookCopy.deletedAt IS NULL')
            ->andWhere('activeBorrow.id IS NULL')
            ->andWhere('bookCopy.shelfLocation IS NOT NULL')
            ->setParameter('editionIds', $editionIds, ArrayParameterType::INTEGER)
            ->orderBy('edition.id', 'ASC')
            ->addOrderBy('bookCopy.shelfLocation', 'ASC')
            ->getQuery()->getArrayResult();

        $locations = [];
        foreach ($rows as $row) {
            $editionId = (int) $row['editionId'];
            if (!in_array($row['location'], $locations[$editionId] ?? [], true)) {
                $locations[$editionId][] = $row['location'];
            }
        }

        return $locations;
    }

    /** @return list<array{id: int, label: string, lft: int, rgt: int}> */
    public function typesForEdition(int $id): array
    {
        return $this->em->createQueryBuilder()
            ->select('DISTINCT workType.id AS id', 'workType.label AS label', 'workType.lft AS lft', 'workType.rgt AS rgt')
            ->from(EditionWork::class, 'classification')
            ->join('classification.work', 'classifiedWork')
            ->join('classifiedWork.type', 'workType')
            ->where('classification.edition = :id')
            ->andWhere('classifiedWork.deletedAt IS NULL')
            ->setParameter('id', $id, Types::INTEGER)
            ->orderBy('workType.lft', 'ASC')
            ->getQuery()->getArrayResult();
    }

    /** @return list<array{name: string, description: ?string}> */
    public function authorsForEdition(int $id): array
    {
        return $this->em->createQueryBuilder()
            ->select('credit.name AS name', 'author.description AS description')
            ->from(Edition::class, 'edition')
            ->join('edition.authorCreditSet', 'credits')
            ->join('credits.credits', 'credit')
            ->leftJoin('credit.author', 'author')
            ->where('edition.id = :id')
            ->setParameter('id', $id, Types::INTEGER)
            ->orderBy('credit.position', 'ASC')
            ->getQuery()->getArrayResult();
    }

    private function bookTitles(): QueryBuilder
    {
        return $this->stockedEditions()
            ->join('edition.aliasSet', 'aliasSet')
            ->join('aliasSet.primary', 'primaryTitle')
            ->join('primaryTitle.alias', 'bookAlias')
            ->leftJoin('edition.format', 'editionFormat');
    }

    private function stockedEditions(): QueryBuilder
    {
        $copies = $this->em->createQueryBuilder()
            ->select('1')
            ->from(Book::class, 'bookCopy')
            ->where('bookCopy.edition = edition.id')
            ->andWhere('bookCopy.deletedAt IS NULL');

        return $this->em->createQueryBuilder()
            ->from(Edition::class, 'edition')
            ->where('edition.deletedAt IS NULL')
            ->andWhere('EXISTS ('.$copies->getDQL().')');
    }

    /** @param list<array{id: int|string}> $editions
     *  @return list<array<string, mixed>>
     */
    private function withCatalogueMetadata(array $editions): array
    {
        if ($editions === []) {
            return [];
        }

        $ids = array_map(static fn (array $edition): int => (int) $edition['id'], $editions);
        $authorRows = $this->em->createQueryBuilder()
            ->select('edition.id AS editionId', 'credit.name AS authorName')
            ->from(Edition::class, 'edition')
            ->join('edition.authorCreditSet', 'creditSet')
            ->join('creditSet.credits', 'credit')
            ->where('edition.id IN (:editionIds)')
            ->setParameter('editionIds', $ids, ArrayParameterType::INTEGER)
            ->orderBy('edition.id', 'ASC')
            ->addOrderBy('credit.position', 'ASC')
            ->getQuery()->getArrayResult();

        $authors = [];
        foreach ($authorRows as $row) {
            $authors[(int) $row['editionId']][] = $row['authorName'];
        }

        $availableCopies = $this->availableCopiesForEditions($ids);
        foreach ($editions as &$edition) {
            $id = (int) $edition['id'];
            $edition['authors'] = implode(', ', $authors[$id] ?? []);
            $edition['availableCopies'] = $availableCopies[$id] ?? 0;
        }
        unset($edition);

        return $editions;
    }
}
