<?php

declare(strict_types=1);

namespace App\Application\Admin\User;

use App\Application\Login\Register\UserRegistrationDto;
use App\Application\User\Account\AccountEmail;
use App\Application\User\Account\EditAccount\AccountDetailsDto;
use App\Entity\User;
use App\Security\Voter\UserManagementVoter;
use Doctrine\ORM\EntityManagerInterface;
use Omines\DataTablesBundle\DataTableFactory;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\ExpressionLanguage\Expression;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\EmailType;
use Symfony\Component\Form\FormError;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapQueryString;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsCsrfTokenValid;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Component\Validator\Constraints as Assert;

#[Route('/admin/users')]
final class UserController extends AbstractController
{
    #[Route('', name: 'app_admin_users')]
    #[IsGranted(UserManagementVoter::USER_LIST)]
    public function index(
        Request $request,
        DataTableFactory $dataTableFactory,
        EntityManagerInterface $em,
        #[MapQueryString(validationFailedStatusCode: Response::HTTP_BAD_REQUEST)] UserTableFilters $filters = new UserTableFilters(),
    ): Response {
        $table = $dataTableFactory->createFromType(UserTableType::class, ['filters' => $filters])
            ->handleRequest($request);

        if ($table->isCallback()) {
            return $table->getResponse();
        }

        $overview = $em->createQueryBuilder()
            ->select('COUNT(user.id) AS total', 'COUNT(user.deletedAt) AS blocked')
            ->from(User::class, 'user');
        // Staff cannot see Admin accounts in the list, so leave them out of the totals too.
        if (!$this->isGranted(UserManagementVoter::USER_ADMIN)) {
            $adminRole = $overview->createNamedParameter(json_encode(User::ROLE_ADMIN, JSON_THROW_ON_ERROR));
            $overview->where("JSON_CONTAINS(user.roles, $adminRole) = 0");
        }

        return $this->render('admin/users.html.twig', [
            'datatable' => $table,
            'overview' => $overview->getQuery()->getSingleResult(),
            'filters' => $filters,
            'roleChoices' => $this->roleChoices(),
        ]);
    }

    #[Route('/{id<\d+>}', name: 'app_admin_user_view', methods: ['GET'])]
    #[IsGranted(UserManagementVoter::USER_VIEW, subject: 'user', statusCode: Response::HTTP_NOT_FOUND)]
    public function view(User $user): Response
    {
        return $this->render('admin/user.html.twig', ['user' => $user, 'roleNames' => UserTableType::roleNames($user)]);
    }

    #[Route('/{id<\d+>}/edit', name: 'app_admin_user_edit', methods: ['GET', 'POST'])]
    #[IsGranted(UserManagementVoter::USER_EDIT, subject: 'user', statusCode: Response::HTTP_NOT_FOUND)]
    public function edit(User $user, Request $request, UserAdministrationProxy $administration, Security $security): Response
    {
        $previousEmail = $user->email;
        $details = new AccountDetailsDto();
        $details->username = $user->username;
        $form = $this->createForm(AccountDetailsDto::class, $details, ['csrf_token_id' => 'admin_user_edit_'.$user->id])
            ->add('email', EmailType::class, [
                'mapped' => false,
                'data' => $previousEmail,
                'constraints' => [
                    new Assert\NotBlank(),
                    // The mailer refuses some addresses the default check allows, such as "a..b@example.com".
                    new Assert\Sequentially([new Assert\Email(), new Assert\Email(mode: Assert\Email::VALIDATION_MODE_STRICT)]),
                    new Assert\Length(max: 254),
                ],
                'help' => 'Changing the email marks it as unverified. The account holder can request a verification link after signing in.',
            ]);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            /** @var string $email */
            $email = $form->get('email')->getData();
            $errors = $administration->updateAccount($user, $details->username, $email);
            if ($errors === []) {
                if ($security->getUser() === $user && $previousEmail !== $user->email) {
                    $logout = $security->logout(false);
                    $response = $this->redirectToRoute('app_login', status: Response::HTTP_SEE_OTHER);
                    foreach ($logout?->headers->getCookies() ?? [] as $cookie) {
                        $response->headers->setCookie($cookie);
                    }
                    $this->addFlash('success', 'Email updated. Sign in with your new address.');

                    return $response;
                }

                $this->addFlash('user_management', 'Account updated.');

                return $this->redirectToRoute('app_admin_user_view', ['id' => $user->id], Response::HTTP_SEE_OTHER);
            }

            foreach ($errors as $field => $message) {
                ($field === '' ? $form : $form->get($field))->addError(new FormError($message));
            }
        }

        return $this->render('admin/user_form.html.twig', ['form' => $form, 'user' => $user]);
    }

    #[Route('/new', name: 'app_admin_user_create', methods: ['GET', 'POST'])]
    #[IsGranted(UserManagementVoter::USER_CREATE)]
    public function create(Request $request, UserAdministrationProxy $administration, AccountEmail $accountEmail): Response
    {
        $details = new UserRegistrationDto();
        $form = $this->createForm(UserRegistrationDto::class, $details, ['csrf_token_id' => 'admin_user_create'])
            ->add('role', ChoiceType::class, [
                'mapped' => false,
                'choices' => $this->roleChoices(),
                'constraints' => [new Assert\NotBlank()],
            ])->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $result = $administration->create($details, $form->get('role')->getData());
            if ($result instanceof User) {
                try {
                    $sent = $accountEmail->sendVerificationLink($result);
                } catch (TransportExceptionInterface) {
                    $sent = false;
                }

                if ($sent) {
                    $this->addFlash('user_management', 'Account created. Verification email sent.');
                } else {
                    $this->addFlash('user_management_error', 'Account created. The user can request a verification link from their profile.');
                }

                return $this->redirectToRoute('app_admin_user_view', ['id' => $result->id], Response::HTTP_SEE_OTHER);
            }

            foreach ($result as $field => $message) {
                ($field === '' ? $form : $form->get($field))->addError(new FormError($message));
            }
        }

        return $this->render('admin/user_form.html.twig', ['form' => $form]);
    }

    #[Route('/{id<\d+>}/role', name: 'app_admin_user_role', methods: ['GET', 'POST'])]
    #[IsGranted(UserManagementVoter::USER_CHANGE_ROLE, subject: 'user')]
    public function changeRole(User $user, Request $request, UserAdministrationProxy $administration): Response
    {
        $choices = $this->roleChoices();
        $roles = array_values(array_intersect($user->roles, $choices));
        $form = $this->createFormBuilder(['role' => count($roles) === 1 ? $roles[0] : null], ['csrf_token_id' => 'admin_user_role_'.$user->id])
            ->add('role', ChoiceType::class, [
                'choices' => $choices,
                'placeholder' => 'Choose a role',
                'constraints' => [new Assert\NotBlank()],
            ])
            ->getForm()
            ->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $administration->changeRole($user, $form->get('role')->getData());
            $this->addFlash('user_management', 'Role updated.');

            return $this->redirectToRoute('app_admin_user_view', ['id' => $user->id], Response::HTTP_SEE_OTHER);
        }

        return $this->render('admin/user_form.html.twig', ['form' => $form, 'user' => $user, 'title' => 'Change role']);
    }

    #[Route('/{id<\d+>}/block', name: 'app_admin_user_block', methods: ['POST'])]
    #[IsGranted(UserManagementVoter::USER_BLOCK, subject: 'user')]
    #[IsCsrfTokenValid(new Expression('"block_user_" ~ args["user"].id'), tokenKey: '_csrf_token')]
    public function block(User $user, UserAdministrationProxy $administration): Response
    {
        $administration->block($user);
        $this->addFlash('user_management', 'Account blocked. Its history was retained.');

        return $this->redirectToRoute('app_admin_user_view', ['id' => $user->id], Response::HTTP_SEE_OTHER);
    }

    #[Route('/{id<\d+>}/restore', name: 'app_admin_user_restore', methods: ['POST'])]
    #[IsGranted(UserManagementVoter::USER_RESTORE, subject: 'user')]
    #[IsCsrfTokenValid(new Expression('"restore_user_" ~ args["user"].id'), tokenKey: '_csrf_token')]
    public function restore(User $user, UserAdministrationProxy $administration): Response
    {
        $administration->restore($user);
        $this->addFlash('user_management', 'Account restored.');

        return $this->redirectToRoute('app_admin_user_view', ['id' => $user->id], Response::HTTP_SEE_OTHER);
    }

    /** @return array<string, string> */
    private function roleChoices(): array
    {
        return UserManagementVoter::visibleRoleChoices($this->isGranted(UserManagementVoter::USER_ADMIN));
    }
}
