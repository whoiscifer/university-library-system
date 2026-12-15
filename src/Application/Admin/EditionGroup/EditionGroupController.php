<?php

declare(strict_types=1);

namespace App\Application\Admin\EditionGroup;

use App\Application\Select2\Select2Choice;
use App\Application\Select2\Select2Query;
use App\Entity\Book\Alias\AliasSet;
use App\Entity\Book\Author\AuthorCreditSet;
use App\Entity\Book\Edition\EditionGroup;
use App\Security\Voter\UserManagementVoter;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\EntityManagerInterface;
use Omines\DataTablesBundle\DataTableFactory;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Form\FormFactoryInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapQueryString;
use Symfony\Component\HttpKernel\Attribute\Serialize;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/admin/edition-group')]
#[IsGranted(UserManagementVoter::ADMIN_AREA_ACCESS)]
final class EditionGroupController extends AbstractController
{
    #[Route('/select2-choices', name: 'app_admin_edition_group_select2_choices', methods: ['GET'], format: 'json')]
    #[Serialize]
    public function getSelect2Choices(
        EntityManagerInterface $em,
        #[MapQueryString(validationFailedStatusCode: Response::HTTP_BAD_REQUEST)] Select2Query $query = new Select2Query(),
    ): Select2Choice {
        $term = trim($query->q);

        $matches = $em->createQueryBuilder()
            ->select('entry.id AS id', 'alias.name AS text')
            ->from(EditionGroup::class, 'entry')
            ->join('entry.aliasSet', 'aliases')
            ->join('aliases.primary', 'primaryAlias')
            ->join('primaryAlias.alias', 'alias')
            ->where('entry.deletedAt IS NULL')
            ->andWhere("alias.name LIKE :term ESCAPE '!'")
            ->setParameter('term', '%'.strtr($term, ['!' => '!!', '%' => '!%', '_' => '!_']).'%', Types::STRING)
            ->orderBy('alias.name', 'ASC')
            ->addOrderBy('entry.id', 'ASC')
            ->setFirstResult(($query->page - 1) * Select2Choice::PAGE_SIZE)
            ->setMaxResults(Select2Choice::PAGE_SIZE + 1)
            ->getQuery()
            ->getArrayResult();

        return Select2Choice::fromPage($matches);
    }

    #[Route('/create', name: 'app_admin_edition_group_create', methods: ['POST'], format: 'json')]
    public function create(Request $request, FormFactoryInterface $forms, EntityManagerInterface $em): JsonResponse
    {
        $entry = new EditionGroup();
        $entry->aliasSet = AliasSet::withPrimaryName('');
        $entry->authorCreditSet = new AuthorCreditSet();
        $entry->authorCreditSet->beginPhrase = '';
        $form = $forms->createNamed('form', EditionGroupEditDto::class, $entry)->handleRequest($request);
        if (!$form->isSubmitted() || !$form->isValid()) {
            return $this->json([
                'error' => 'Check the submitted fields and try again. If the problem persists, reload the page.',
            ], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        $em->persist($entry);
        $em->flush();

        return $this->json(['id' => $entry->id, 'label' => $entry->aliasSet->getPrimaryAlias()->name], Response::HTTP_CREATED);
    }

    #[Route('', name: 'app_admin_edition_groups')]
    public function index(Request $request, DataTableFactory $dataTableFactory): Response
    {
        $table = $dataTableFactory->createFromType(EditionGroupTableType::class)
            ->handleRequest($request);

        if ($table->isCallback()) {
            return $table->getResponse();
        }

        return $this->render('admin/book/edition_group/edition_groups.html.twig', ['datatable' => $table]);
    }

    #[Route('/{id}', name: 'app_admin_edition_group', requirements: ['id' => '\d+'])]
    public function details(EditionGroup $editionGroup): Response
    {
        if ($editionGroup->isDeleted()) {
            throw $this->createNotFoundException();
        }

        return $this->render('admin/book/edition_group/edition_group.html.twig', ['record' => $editionGroup]);
    }

    #[Route('/new', name: 'app_admin_edition_group_new', methods: ['GET', 'POST'])]
    public function new(Request $request, EntityManagerInterface $em): Response
    {
        $group = new EditionGroup();
        $group->aliasSet = AliasSet::withPrimaryName('');
        $group->authorCreditSet = new AuthorCreditSet();
        $group->authorCreditSet->beginPhrase = '';
        $form = $this->createForm(EditionGroupEditDto::class, $group)->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid()) {
            $em->persist($group);
            $em->flush();

            return $this->redirectToRoute('app_admin_edition_group', ['id' => $group->id], Response::HTTP_SEE_OTHER);
        }

        return $this->render('admin/book/_catalogue_form.html.twig', [
            'pageTitle' => 'Add edition group',
            'backUrl' => $this->generateUrl('app_admin_edition_groups'),
            'editing' => false, 'form' => $form,
        ]);
    }

    #[Route('/{id}/edit', name: 'app_admin_edition_group_edit', requirements: ['id' => '\d+'], methods: ['GET', 'POST'])]
    public function edit(EditionGroup $editionGroup, Request $request, EntityManagerInterface $em): Response
    {
        if ($editionGroup->isDeleted()) {
            throw $this->createNotFoundException();
        }

        $form = $this->createForm(EditionGroupEditDto::class, $editionGroup)->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid()) {
            $em->flush();

            return $this->redirectToRoute('app_admin_edition_group', ['id' => $editionGroup->id], Response::HTTP_SEE_OTHER);
        }

        return $this->render('admin/book/_catalogue_form.html.twig', [
            'pageTitle' => 'Edit edition group',
            'backUrl' => $this->generateUrl('app_admin_edition_group', ['id' => $editionGroup->id]),
            'editing' => true, 'form' => $form, 'record' => $editionGroup,
        ]);
    }

    #[Route('/{id}/delete', name: 'app_admin_edition_group_delete', requirements: ['id' => '\d+'], methods: ['GET', 'POST'])]
    public function delete(EditionGroup $editionGroup, Request $request, EntityManagerInterface $em): Response
    {
        if ($editionGroup->isDeleted()) {
            throw $this->createNotFoundException();
        }

        $form = $this->createFormBuilder(null, ['csrf_token_id' => 'delete_edition_group_'.$editionGroup->id])
            ->getForm()->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid()) {
            $editionGroup->setDeletedAt(new \DateTime());
            $em->flush();
            $this->addFlash('catalogue_success', 'Edition group removed.');

            return $this->redirectToRoute('app_admin_edition_groups', status: Response::HTTP_SEE_OTHER);
        }

        return $this->render('admin/book/_catalogue_delete.html.twig', [
            'record' => $editionGroup, 'recordLabel' => 'edition group',
            'detailsRoute' => 'app_admin_edition_group', 'form' => $form,
        ]);
    }
}
