<?php

declare(strict_types=1);

namespace App\Application\Admin\Book;

use App\Entity\Book;
use App\Entity\Book\Alias;
use App\Entity\Book\Edition;
use App\Entity\Borrow;
use App\Entity\File;
use App\File\FileService;
use App\File\NoSupportedFileStore;
use App\File\Store\LocalFileStore;
use App\Repository\BorrowRepository;
use App\Security\Voter\UserManagementVoter;
use Closure;
use DateTime;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Omines\DataTablesBundle\DataTableFactory;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Form\FormError;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\HttpFoundation\File\Exception\FileException;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/admin/book')]
#[IsGranted(UserManagementVoter::ADMIN_AREA_ACCESS)]
final class BookController extends AbstractController
{
    public function __construct(private readonly FileService $fileService)
    {
    }

    #[Route('', name: 'app_admin_books', methods: ['GET'])]
    public function index(Request $request, DataTableFactory $dataTableFactory): Response
    {
        $table = $dataTableFactory
            ->createFromType(BookTableType::class)
            ->handleRequest($request);

        if ($table->isCallback()) {
            return $table->getResponse();
        }

        return $this->render('admin/book/books.html.twig', [
            'datatable' => $table,
        ]);
    }

    #[Route('/new', name: 'app_admin_book_new', methods: ['GET', 'POST'])]
    public function new(Request $request, EntityManagerInterface $em): Response
    {
        $book = new Book();
        $book->shelfLocation = null;
        $book->comment = null;

        if ($request->isMethod('GET') && $request->query->has('edition')) {
            $edition = $em->getRepository(Edition::class)->findOneBy([
                'id' => $request->query->getInt('edition'),
                'deletedAt' => null,
            ]);
            if (null !== $edition) {
                $book->edition = $edition;
            }
        }

        $form = $this->createForm(BookEditDto::class, $book)->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid() && $this->saveWithImages($form, static function (array $images) use ($em, $book): void {
            foreach ($images as $image) {
                $book->addImage($image);
            }
            $em->persist($book);
            $em->flush();
        })) {
            $this->addFlash('book_success', 'Book copy added.');

            return $this->redirectToRoute('app_admin_book', ['id' => $book->id], Response::HTTP_SEE_OTHER);
        }

        return $this->render('admin/book/book_new.html.twig', ['book' => null, 'form' => $form]);
    }

    #[Route('/{id}', name: 'app_admin_book', requirements: ['id' => '\d+'], methods: ['GET'])]
    public function details(Book $book, BorrowRepository $borrows, LocalFileStore $files): Response
    {
        if ($book->isDeleted()) {
            throw $this->createNotFoundException();
        }

        return $this->render('admin/book/book.html.twig', [
            'book' => $book,
            'onLoan' => $borrows->findActiveByBook($book) !== null,
            'images' => $this->imagePreviews($book, $files),
        ]);
    }

    #[Route('/{id}/edit', name: 'app_admin_book_edit', requirements: ['id' => '\d+'], methods: ['GET', 'POST'])]
    public function edit(Book $book, Request $request, EntityManagerInterface $em, LocalFileStore $files): Response
    {
        if ($book->isDeleted()) {
            throw $this->createNotFoundException();
        }

        // Keep form changes separate from the managed copy until its row is locked.
        $form = $this->createForm(BookEditDto::class, clone $book)->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid() && $this->saveWithImages($form, function (array $images) use ($em, $book, $form): void {
            $em->wrapInTransaction(function () use ($em, $book, $form, $images): void {
                $em->refresh($book, LockMode::PESSIMISTIC_WRITE);

                if ($book->isDeleted()) {
                    throw $this->createNotFoundException();
                }

                $mapper = $form->getConfig()->getDataMapper();
                assert(null !== $mapper);
                $mapper->mapFormsToData($form, $book);

                foreach ($images as $image) {
                    $book->addImage($image);
                }
            });
        })) {
            $this->addFlash('book_success', 'Book copy updated.');

            return $this->redirectToRoute('app_admin_book', ['id' => $book->id], Response::HTTP_SEE_OTHER);
        }

        return $this->render('admin/book/book_new.html.twig', [
            'book' => $book,
            'form' => $form,
            'images' => $this->imagePreviews($book, $files),
        ]);
    }

    #[Route('/{id}/delete', name: 'app_admin_book_delete', requirements: ['id' => '\d+'], methods: ['GET', 'POST'])]
    public function delete(Book $book, Request $request, EntityManagerInterface $em, BorrowRepository $borrows): Response
    {
        if ($book->isDeleted()) {
            throw $this->createNotFoundException();
        }

        $form = $this->createFormBuilder(null, ['csrf_token_id' => 'delete_book_' . $book->id])
            ->getForm()
            ->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $deleted = $em->wrapInTransaction(function () use ($em, $book, $borrows): bool {
                $em->refresh($book, LockMode::PESSIMISTIC_WRITE);

                if ($borrows->findActiveByBook($book) !== null) {
                    return false;
                }

                $book->setDeletedAt(new DateTime());

                return true;
            });
            if ($deleted) {
                $this->addFlash('book_success', 'Book copy removed.');

                return $this->redirectToRoute('app_admin_books', status: Response::HTTP_SEE_OTHER);
            }

            $form->addError(new FormError('Return this copy before removing it.'));
        }

        return $this->render('admin/book/book_copy_delete.html.twig', ['book' => $book, 'form' => $form]);
    }

    /** @param Closure(list<File>): void $save */
    private function saveWithImages(FormInterface $form, Closure $save): bool
    {
        $images = [];
        $saved = false;
        try {
            try {
                foreach ($form->get('images')->getData() as $upload) {
                    $images[] = $this->fileService->Upload($upload);
                }
            } catch (FileException|NoSupportedFileStore) {
                $form->get('images')->addError(new FormError('Could not store the copy images. Select the files and try again.'));

                return false;
            }

            $save($images);
            $saved = true;

            return true;
        } finally {
            if (!$saved) {
                foreach ($images as $image) {
                    $this->fileService->Delete($image);
                }
            }
        }
    }

    /** @return list<array{url: string, filename: string}> */
    private function imagePreviews(Book $book, LocalFileStore $files): array
    {
        $images = [];
        foreach ($book->imageSet->files ?? [] as $image) {
            if (!preg_match('~^local:(?:[a-zA-Z0-9_-]+/)*[a-zA-Z0-9_-][a-zA-Z0-9_.-]*$~D', $image->path)) {
                continue;
            }
            $url = $files->Resolve($image->path);
            if (null !== $url) {
                $images[] = ['url' => $url, 'filename' => $image->filename];
            }
        }

        return $images;
    }

    #[Route('/search', name: 'app_admin_book_search', methods: ['GET'], priority: 10)]
    public function search(
        Request                $request,
        EntityManagerInterface $em
    ): JsonResponse
    {
        if (
            !$this->isGranted('ROLE_ADMIN')
            && !$this->isGranted('ROLE_STAFF')
        ) {
            return $this->json([
                'status' => 'F',
                'message' => 'Forbidden',
            ], Response::HTTP_FORBIDDEN);
        }
        $search = trim(
            $request->query->getString('q', '')
        );

        $availableOnly = $request->query
            ->getBoolean('availableOnly', false);

        $offset = max(
            0,
            $request->query->getInt('offset', 0)
        );

        $limit = 20;

        $qb = $em->createQueryBuilder()
            ->select(
                'book.id AS id',
                'book.shelfLocation AS location',
                'edition.id AS editionId',
                'aliasSet.id AS aliasSetId',
                'primaryAlias.name AS primaryTitle',
                'condition.label AS conditionLabel',
                'format.label AS formatLabel'
            )
            ->from(Book::class, 'book')
            ->leftJoin('book.condition', 'condition')
            ->leftJoin('book.edition', 'edition')
            ->leftJoin('edition.format', 'format')
            ->leftJoin('edition.aliasSet', 'aliasSet')
            ->leftJoin('aliasSet.primary', 'primaryEntry')
            ->leftJoin('primaryEntry.alias', 'primaryAlias')
            ->where('book.deletedAt IS NULL')
            ->orderBy('book.id', 'ASC');

        /*
         * Search by:
         * - Primary book title
         * - Alternative book titles
         * - Physical book ID
         * - Shelf location
         */
        if ($search !== '') {
            $aliasSearchQuery = $em
                ->createQueryBuilder()
                ->select('searchAlias.id')
                ->from(Alias::class, 'searchAlias')
                ->where('searchAlias.set = aliasSet')
                ->andWhere(
                    'LOWER(searchAlias.name) LIKE :search'
                );

            $conditions = $qb->expr()->orX(
                'LOWER(primaryAlias.name) LIKE :search',
                'LOWER(book.shelfLocation) LIKE :search',
                $qb->expr()->exists(
                    $aliasSearchQuery->getDQL()
                )
            );

            $qb->setParameter(
                'search',
                '%' . mb_strtolower($search) . '%'
            );

            $normalizedId = ltrim($search, '#');

            if (
                $normalizedId !== ''
                && ctype_digit($normalizedId)
            ) {
                $conditions->add(
                    'book.id = :bookId'
                );

                $qb->setParameter(
                    'bookId',
                    (int)$normalizedId
                );
            }

            $qb->andWhere($conditions);
        }

        $activeBorrowRows = $em
            ->createQueryBuilder()
            ->select(
                'DISTINCT IDENTITY(activeBorrow.book) AS bookId'
            )
            ->from(Borrow::class, 'activeBorrow')
            ->where('activeBorrow.returnedAt IS NULL')
            ->andWhere('activeBorrow.deletedAt IS NULL')
            ->getQuery()
            ->getArrayResult();

        $borrowedBookIds = array_map(
            static fn(array $row): int => (int)$row['bookId'],
            $activeBorrowRows
        );

        $borrowedLookup = array_fill_keys(
            $borrowedBookIds,
            true
        );

        if (
            $availableOnly
            && $borrowedBookIds !== []
        ) {
            $qb->andWhere(
                $qb->expr()->notIn(
                    'book.id',
                    ':borrowedBookIds'
                )
            );

            $qb->setParameter(
                'borrowedBookIds',
                $borrowedBookIds
            );
        }

        $rows = $qb
            ->setFirstResult($offset)
            ->setMaxResults($limit + 1)
            ->getQuery()
            ->getArrayResult();

        $more = count($rows) > $limit;

        $rows = array_slice(
            $rows,
            0,
            $limit
        );

        $aliasSetIds = [];

        foreach ($rows as $row) {
            if ($row['aliasSetId'] !== null) {
                $aliasSetIds[] =
                    (int)$row['aliasSetId'];
            }
        }

        $aliasSetIds = array_values(
            array_unique($aliasSetIds)
        );

        $aliasesBySet = [];

        if ($aliasSetIds !== []) {
            $aliasRows = $em
                ->createQueryBuilder()
                ->select(
                    'IDENTITY(bookAlias.set) AS setId',
                    'bookAlias.name AS name'
                )
                ->from(Alias::class, 'bookAlias')
                ->where(
                    'IDENTITY(bookAlias.set) IN (:setIds)'
                )
                ->setParameter(
                    'setIds',
                    $aliasSetIds
                )
                ->orderBy('bookAlias.id', 'ASC')
                ->getQuery()
                ->getArrayResult();

            foreach ($aliasRows as $aliasRow) {
                $setId = (int)$aliasRow['setId'];

                $name = trim(
                    (string)$aliasRow['name']
                );

                if ($name === '') {
                    continue;
                }

                $aliasesBySet[$setId][] = $name;
            }
        }

        $books = [];

        foreach ($rows as $row) {
            $id = (int)$row['id'];

            $aliasSetId = $row['aliasSetId'] !== null
                ? (int)$row['aliasSetId']
                : null;

            $aliases = $aliasSetId !== null
                ? ($aliasesBySet[$aliasSetId] ?? [])
                : [];

            $aliases = array_values(
                array_unique($aliases)
            );

            $title = trim(
                (string)($row['primaryTitle'] ?? '')
            );

            if ($title === '') {
                $title = $aliases[0] ?? '';
            }

            if ($title === '') {
                $title = sprintf(
                    'Book #%d',
                    $id
                );
            }

            $location = trim(
                (string)($row['location'] ?? '')
            );

            $conditionLabel = trim(
                (string)($row['conditionLabel'] ?? '')
            );

            $formatLabel = trim(
                (string)($row['formatLabel'] ?? '')
            );

            $books[] = [
                'id' => $id,

                'title' => $title,

                'aliases' => $aliases,

                'location' => $location !== ''
                    ? $location
                    : 'Not specified',

                'conditionLabel' => $conditionLabel !== ''
                    ? $conditionLabel
                    : 'Unknown',

                'formatLabel' => $formatLabel !== ''
                    ? $formatLabel
                    : 'Unknown',

                'available' => !isset(
                    $borrowedLookup[$id]
                ),
            ];
        }

        return $this->json([
            'status' => 'S',
            'data' => $books,
            'more' => $more,
        ]);
    }
}
