<?php

declare(strict_types=1);

namespace App\Application\Admin\Series;

use App\Application\Select2\Select2Choice;
use App\Application\Select2\Select2Query;
use App\Entity\Book\Alias\AliasSet;
use App\Entity\Book\Series;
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

#[Route('/admin/series')]
#[IsGranted(UserManagementVoter::ADMIN_AREA_ACCESS)]
final class SeriesController extends AbstractController
{
    #[Route('/select2-choices', name: 'app_admin_series_select2_choices', methods: ['GET'], format: 'json')]
    #[Serialize]
    public function getSelect2Choices(
        EntityManagerInterface $em,
        #[MapQueryString(validationFailedStatusCode: Response::HTTP_BAD_REQUEST)] Select2Query $query = new Select2Query(),
    ): Select2Choice {
        $term = trim($query->q);

        $matches = $em->createQueryBuilder()
            ->select('entry.id AS id', 'alias.name AS text')
            ->from(Series::class, 'entry')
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

    #[Route('/create', name: 'app_admin_series_create', methods: ['POST'], format: 'json')]
    public function create(Request $request, FormFactoryInterface $forms, EntityManagerInterface $em): JsonResponse
    {
        $entry = new Series();
        $entry->aliasSet = AliasSet::withPrimaryName('');
        $form = $forms->createNamed('form', SeriesEditDto::class, $entry)->handleRequest($request);
        if (!$form->isSubmitted() || !$form->isValid()) {
            return $this->json([
                'error' => 'Check the submitted fields and try again. If the problem persists, reload the page.',
            ], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        $em->persist($entry);
        $em->flush();

        return $this->json(['id' => $entry->id, 'label' => $entry->aliasSet->getPrimaryAlias()->name], Response::HTTP_CREATED);
    }

    #[Route('', name: 'app_admin_seriess')]
    public function index(Request $request, DataTableFactory $dataTableFactory): Response
    {
        $table = $dataTableFactory->createFromType(SeriesTableType::class)
            ->handleRequest($request);

        if ($table->isCallback()) {
            return $table->getResponse();
        }

        return $this->render('admin/book/series/seriess.html.twig', ['datatable' => $table]);
    }

    #[Route('/{id}', name: 'app_admin_series', requirements: ['id' => '\d+'])]
    public function details(Series $series): Response
    {
        if ($series->isDeleted()) {
            throw $this->createNotFoundException();
        }

        return $this->render('admin/book/series/series.html.twig', ['record' => $series]);
    }

    #[Route('/new', name: 'app_admin_series_new', methods: ['GET', 'POST'])]
    public function new(Request $request, EntityManagerInterface $em): Response
    {
        $series = new Series();
        $series->aliasSet = AliasSet::withPrimaryName('');
        $form = $this->createForm(SeriesEditDto::class, $series)->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid()) {
            $em->persist($series);
            $em->flush();

            return $this->redirectToRoute('app_admin_series', ['id' => $series->id], Response::HTTP_SEE_OTHER);
        }

        return $this->render('admin/book/_catalogue_form.html.twig', [
            'pageTitle' => 'Add series',
            'backUrl' => $this->generateUrl('app_admin_seriess'),
            'editing' => false, 'form' => $form,
        ]);
    }

    #[Route('/{id}/edit', name: 'app_admin_series_edit', requirements: ['id' => '\d+'], methods: ['GET', 'POST'])]
    public function edit(Series $series, Request $request, EntityManagerInterface $em): Response
    {
        if ($series->isDeleted()) {
            throw $this->createNotFoundException();
        }

        $form = $this->createForm(SeriesEditDto::class, $series)->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid()) {
            $em->flush();

            return $this->redirectToRoute('app_admin_series', ['id' => $series->id], Response::HTTP_SEE_OTHER);
        }

        return $this->render('admin/book/_catalogue_form.html.twig', [
            'pageTitle' => 'Edit series',
            'backUrl' => $this->generateUrl('app_admin_series', ['id' => $series->id]),
            'editing' => true, 'form' => $form, 'record' => $series,
        ]);
    }

    #[Route('/{id}/delete', name: 'app_admin_series_delete', requirements: ['id' => '\d+'], methods: ['GET', 'POST'])]
    public function delete(Series $series, Request $request, EntityManagerInterface $em): Response
    {
        if ($series->isDeleted()) {
            throw $this->createNotFoundException();
        }

        $form = $this->createFormBuilder(null, ['csrf_token_id' => 'delete_series_'.$series->id])
            ->getForm()->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid()) {
            $series->setDeletedAt(new \DateTime());
            $em->flush();
            $this->addFlash('catalogue_success', 'Series removed.');

            return $this->redirectToRoute('app_admin_seriess', status: Response::HTTP_SEE_OTHER);
        }

        return $this->render('admin/book/_catalogue_delete.html.twig', [
            'record' => $series, 'recordLabel' => 'series',
            'detailsRoute' => 'app_admin_series', 'form' => $form,
        ]);
    }
}
