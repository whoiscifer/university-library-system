<?php

declare(strict_types=1);

namespace App\Application\Admin\LibraryCard;

use App\Entity\CardRenewal;
use App\Entity\LibraryCard;
use App\Entity\User;
use App\Security\Voter\UserManagementVoter;
use DateTimeImmutable;
use DateTimeZone;
use Doctrine\ORM\EntityManagerInterface;
use Omines\DataTablesBundle\DataTableFactory;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/admin/user')]
final class LibraryCardController  extends AbstractController
{
    #[Route('', name: 'app_admin_librarycards')]
    public function index(Request $request, DataTableFactory $dataTableFactory): Response
    {
        $table = $dataTableFactory->createFromType(LibraryCardTableType::class)
            ->handleRequest($request);

        if ($table->isCallback()) {
            return $table->getResponse();
        }

        return $this->render('admin/librarycards.html.twig', ['datatable' => $table]);
    }

    #[Route('/register', name: 'app_admin_librarycard_register', methods: ['GET', 'POST'])]
    public function register(Request $request, EntityManagerInterface $entityManager): Response
    {
        $query = $entityManager->getRepository(User::class)
            ->createQueryBuilder('user')
            ->leftJoin('user.libraryCard', 'libraryCard')
            ->andWhere('libraryCard.user IS NULL')
            ->orderBy('user.username', 'ASC');

        if (!$this->isGranted(UserManagementVoter::USER_ADMIN)) {
            $adminRole = $query->createNamedParameter(json_encode(User::ROLE_ADMIN, JSON_THROW_ON_ERROR));
            $query->andWhere("JSON_CONTAINS(user.roles, $adminRole) = 0");
        }

        $users = $query->getQuery()->getResult();

        $form = $this->createForm(RegisterLibraryCardFormType::class, null, [
            'users' => $users,
            'action' => $this->generateUrl('app_admin_librarycard_register'),
            'method' => 'POST',
        ]);

        $form->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid()) {
            $data = $form->getData();
            /** @var User $user */
            $user = $data['user'];

            if (!$this->isGranted(UserManagementVoter::USER_VIEW, $user)) {
                throw $this->createNotFoundException('User not found.');
            }

            if ($user->libraryCard !== null) {
                $this->addFlash('warning', 'This user already has a library card.');

                return $this->redirectToRoute('app_admin_librarycards');
            }

            $card = new LibraryCard();
            $card->user = $user;
            $card->cardHolderName = trim($data['cardHolderName']);
            $user->libraryCard = $card;

            $initialExpiry = new CardRenewal();
            $initialExpiry->libraryCard = $card;
            $kualaLumpur = new DateTimeZone('Asia/Kuala_Lumpur');
            $initialExpiry->expiresAt = (new DateTimeImmutable('now', $kualaLumpur))
                ->setTime(0, 0)
                ->modify('+1 month')
                ->setTimezone(new DateTimeZone('UTC'));
            $card->renewals->add($initialExpiry);

            $entityManager->persist($card);
            $entityManager->flush();

            $this->addFlash('success', sprintf('Library card registered for %s.', $user->username));

            return $this->redirectToRoute('app_admin_librarycards', status: Response::HTTP_SEE_OTHER);
        }

        return $this->render('admin/librarycard_register.html.twig', [
            'form' => $form,
            'noUsers' => $users === [],
        ]);
    }

    #[Route('/{id}/renew', name: 'app_admin_librarycard_renew', requirements: ['id' => '\\d+'], methods: ['POST'])]
    public function renew(int $id, Request $request, EntityManagerInterface $entityManager): Response
    {
        if (!$this->isCsrfTokenValid('renew_library_card_' . $id, (string) $request->request->get('_token'))) {
            throw $this->createAccessDeniedException('Invalid renewal request.');
        }

        $user = $entityManager->getRepository(User::class)->find($id);
        if (!$user instanceof User || !$this->isGranted(UserManagementVoter::USER_VIEW, $user) || $user->libraryCard === null) {
            throw $this->createNotFoundException('Library card not found.');
        }

        $now = new DateTimeImmutable('now', new DateTimeZone('UTC'));
        if ($user->libraryCard->isValidAt($now)) {
            $this->addFlash('warning', 'This library card is still valid. It cannot be renewed yet.');

            return $this->redirectToRoute('app_admin_librarycards', status: Response::HTTP_SEE_OTHER);
        }

        $renewal = new CardRenewal();
        $renewal->libraryCard = $user->libraryCard;
        $kualaLumpur = new DateTimeZone('Asia/Kuala_Lumpur');
        $renewal->expiresAt = (new DateTimeImmutable('now', $kualaLumpur))
            ->setTime(0, 0)
            ->modify('+1 year')
            ->setTimezone(new DateTimeZone('UTC'));

        $entityManager->persist($renewal);
        $entityManager->flush();

        $this->addFlash('success', sprintf('Library card renewed for %s.', $user->username));

        return $this->redirectToRoute('app_admin_librarycards', status: Response::HTTP_SEE_OTHER);
    }

    #[Route('/{id}', name: 'app_admin_librarycard', requirements: ['id' => '\\d+'])]
    public function details(User $user): Response
    {
        if (!$this->isGranted(UserManagementVoter::USER_ADMIN)) {
            if (!$this->isGranted(UserManagementVoter::USER_VIEW, $user)) {
                throw $this->createNotFoundException('Library card not found.');
            }
        }

        return $this->render('user/components/LibraryCard.html.twig', [
            'user' => $user,
        ]);
    }
}
