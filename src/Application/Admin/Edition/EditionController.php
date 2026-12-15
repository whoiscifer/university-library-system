<?php

declare(strict_types=1);

namespace App\Application\Admin\Edition;

use App\Application\Admin\Author\AuthorEditDto;
use App\Application\Select2\Select2Choice;
use App\Application\Select2\Select2Query;
use App\Application\Admin\Publisher\PublisherEditDto;
use App\Application\Admin\Work\WorkEditDto;
use App\Application\User\CatalogueCovers;
use App\Entity\Book\Edition;
use App\Security\Voter\UserManagementVoter;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\EntityManagerInterface;
use Omines\DataTablesBundle\DataTableFactory;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Form\FormFactoryInterface;
use Symfony\Component\Form\FormView;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapQueryString;
use Symfony\Component\HttpKernel\Attribute\Serialize;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/admin/edition')]
#[IsGranted(UserManagementVoter::ADMIN_AREA_ACCESS)]
final class EditionController extends AbstractController
{
    #[Route('/select2-choices', name: 'app_admin_edition_select2_choices', methods: ['GET'], format: 'json')]
    #[Serialize]
    public function getSelect2Choices(
        EntityManagerInterface $em,
        #[MapQueryString(validationFailedStatusCode: Response::HTTP_BAD_REQUEST)] Select2Query $query = new Select2Query(),
    ): Select2Choice {
        $term = trim($query->q);

        $choices = $em->createQueryBuilder()
            ->select(
                'entry.id AS id',
                'alias.name AS text',
                'entry.disambiguation AS disambiguation',
                'publisherAlias.name AS publisher',
                'editionFormat.label AS format',
            )
            ->from(Edition::class, 'entry')
            ->join('entry.aliasSet', 'aliases')
            ->join('aliases.primary', 'primaryAlias')
            ->join('primaryAlias.alias', 'alias')
            ->leftJoin('entry.publisher', 'editionPublisher')
            ->leftJoin('editionPublisher.aliasSet', 'publisherAliases')
            ->leftJoin('publisherAliases.primary', 'publisherPrimary')
            ->leftJoin('publisherPrimary.alias', 'publisherAlias')
            ->leftJoin('entry.format', 'editionFormat')
            ->where('entry.deletedAt IS NULL');

        $filter = "alias.name LIKE :term ESCAPE '!'";
        if (preg_match('/^#?([0-9]{1,10})$/', $term, $id)) {
            $filter = '('.$filter.' OR entry.id = :id)';
            $choices->setParameter('id', (int) $id[1], Types::INTEGER);
        }

        $matches = $choices
            ->andWhere($filter)
            ->setParameter('term', '%'.strtr($term, ['!' => '!!', '%' => '!%', '_' => '!_']).'%', Types::STRING)
            ->orderBy('alias.name', 'ASC')
            ->addOrderBy('entry.id', 'ASC')
            ->setFirstResult(($query->page - 1) * Select2Choice::PAGE_SIZE)
            ->setMaxResults(Select2Choice::PAGE_SIZE + 1)
            ->getQuery()
            ->getArrayResult();

        $rows = array_map(static function (array $match): array {
            $details = array_map(
                static fn (?string $value): string => trim($value ?? ''),
                [$match['disambiguation'], $match['publisher'], $match['format']],
            );

            return [
                'id' => $match['id'],
                'text' => $match['text'],
                'subtitle' => implode(' · ', array_filter($details, static fn (string $value): bool => '' !== $value)),
            ];
        }, $matches);

        return Select2Choice::fromPage($rows);
    }

    #[Route('/create', name: 'app_admin_edition_create', methods: ['POST'], format: 'json')]
    public function create(Request $request, FormFactoryInterface $forms, EditionSave $save): JsonResponse
    {
        $entry = EditionEditDto::newEdition();
        $form = $forms->createNamed('form', EditionEditDto::class, $entry)->handleRequest($request);
        if (!$form->isSubmitted() || !$form->isValid() || !$save->save($entry, $form)) {
            return $this->json([
                'error' => 'Check the submitted fields and try again. If the problem persists, reload the page.',
            ], Response::HTTP_UNPROCESSABLE_ENTITY);
        }


        return $this->json(['id' => $entry->id, 'label' => $entry->aliasSet->getPrimaryAlias()->name], Response::HTTP_CREATED);
    }

    #[Route('', name: 'app_admin_editions')]
    public function index(Request $request, DataTableFactory $dataTableFactory): Response
    {
        $table = $dataTableFactory->createFromType(EditionTableType::class)
            ->handleRequest($request);

        if ($table->isCallback()) {
            return $table->getResponse();
        }

        return $this->render('admin/book/edition/editions.html.twig', ['datatable' => $table]);
    }

    #[Route('/new', name: 'app_admin_edition_new', methods: ['GET', 'POST'])]
    public function new(Request $request, FormFactoryInterface $forms, EditionSave $save): Response
    {
        $edition = EditionEditDto::newEdition();
        $form = $this->createForm(EditionEditDto::class, $edition, ['require_author' => true])->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid() && $save->save($edition, $form)) {
            return $this->redirectToRoute('app_admin_edition', ['id' => $edition->id], Response::HTTP_SEE_OTHER);
        }

        return $this->render('admin/book/edition/edition_new.html.twig', [
            'form' => $form,
            'entryForms' => $this->entryForms($forms),
            'editing' => false,
            'cover' => null,
        ]);
    }

    #[Route('/{id}/edit', name: 'app_admin_edition_edit', requirements: ['id' => '\d+'], methods: ['GET', 'POST'])]
    public function edit(Edition $edition, Request $request, FormFactoryInterface $forms, EditionSave $save, CatalogueCovers $covers): Response
    {
        if ($edition->isDeleted() || null === $edition->id) {
            throw $this->createNotFoundException();
        }

        $cover = $covers->forEditions([$edition->id])[$edition->id] ?? null;
        $form = $this->createForm(EditionEditDto::class, $edition)->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid() && $save->save($edition, $form)) {
            return $this->redirectToRoute('app_admin_edition', ['id' => $edition->id], Response::HTTP_SEE_OTHER);
        }

        return $this->render('admin/book/edition/edition_new.html.twig', [
            'form' => $form,
            'entryForms' => $this->entryForms($forms),
            'editing' => true,
            'editionId' => $edition->id,
            'cover' => $cover,
        ]);
    }

    /** @return array<string, FormView> */
    private function entryForms(FormFactoryInterface $forms): array
    {
        return [
            'author' => $forms->createNamed('form', AuthorEditDto::class)->createView(),
            'publisher' => $forms->createNamed('form', PublisherEditDto::class)->createView(),
            'work' => $forms->createNamed('form', WorkEditDto::class)->createView(),
        ];
    }

    #[Route('/{id}', name: 'app_admin_edition', requirements: ['id' => '\d+'], methods: ['GET'])]
    public function details(Edition $edition, CatalogueCovers $covers): Response
    {
        if ($edition->isDeleted() || null === $edition->id) {
            throw $this->createNotFoundException();
        }

        return $this->render('admin/book/edition/edition.html.twig', [
            'edition' => $edition,
            'cover' => $covers->forEditions([$edition->id])[$edition->id] ?? null,
        ]);
    }
}
