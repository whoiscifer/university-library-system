<?php

declare(strict_types=1);

namespace App\Application\User\Account;

use App\Application\Login\Auth\EmailAuth\AccountEmailType;
use App\Application\User\Account\EditAccount\AccountDetailsDto;
use App\Application\User\Account\EditAccount\AccountDetailsUpdater;
use App\Application\User\Account\EditAccount\AccountPasswordDto;
use App\Application\User\Account\EditAccount\EmailTwoFactorPreferenceDto;
use App\Entity\User;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\Form\FormError;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Exception\CustomUserMessageAccountStatusException;
use Symfony\Component\Security\Core\User\UserCheckerInterface;
use Symfony\Component\Security\Core\User\UserInterface;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Component\Security\Http\Event\CheckRefreshedUserEvent;

final class AccountController extends AbstractController implements UserCheckerInterface
{
    private const string SESSION_CREDENTIALS = 'account_session_credentials';

    public function __construct(private readonly TokenStorageInterface $tokenStorage)
    {
    }

    #[Route('/profile', name: 'app_profile', methods: ['GET'])]
    #[IsGranted('IS_AUTHENTICATED_FULLY')]
    public function profile(#[CurrentUser] User $user, AccountEmail $accountEmail): Response
    {
        return $this->render('user/profile.html.twig', [
            'user' => $user,
            'emailForm' => $this->createForm(AccountEmailType::class),
            'resendDelay' => $accountEmail->resendDelay($user),
        ]);
    }

    #[Route('/account/edit', name: 'app_account_edit', methods: ['GET', 'POST'])]
    #[IsGranted('IS_AUTHENTICATED_FULLY')]
    public function edit(Request $request, #[CurrentUser] User $user, AccountDetailsUpdater $updater): Response
    {
        $form = $this->usernameForm($user);
        $details = $form->getData();
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            if ($updater->updateUsername($user, $details->username)) {
                $this->addFlash('account_username', 'Your username was saved.');

                return $this->redirectToRoute('app_account_edit', status: Response::HTTP_SEE_OTHER);
            }

            $form->get('username')->addError(new FormError('This username is already in use.'));
        }

        return $this->renderEditor($user, username: $form);
    }

    #[Route('/account/password', name: 'app_account_password', methods: ['POST'])]
    #[IsGranted('IS_AUTHENTICATED_FULLY')]
    public function password(Request $request, #[CurrentUser] User $user, AccountDetailsUpdater $updater): Response
    {
        $details = new AccountPasswordDto();
        $form = $this->passwordForm($details)->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            if ($updater->updatePassword($user, $details)) {
                $this->addFlash('account_password', 'Password updated. Your other sessions have been signed out.');

                return $this->keepCurrentSession($request, $user);
            }

            $form->get('currentPassword')->addError(new FormError('Your account credentials changed. Sign in and try again.'));
        }

        return $this->renderEditor($user, password: $form);
    }

    #[Route('/account/email-two-factor', name: 'app_account_email_two_factor', methods: ['POST'])]
    #[IsGranted('IS_AUTHENTICATED_FULLY')]
    public function emailTwoFactor(Request $request, #[CurrentUser] User $user, AccountDetailsUpdater $updater, Security $security): Response
    {
        $details = new EmailTwoFactorPreferenceDto($user->emailTwoFactorEnabled);
        $form = $this->emailTwoFactorForm($details)->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $error = $updater->updateEmailTwoFactor($user, $details);
            if ($error === null) {
                return $this->signOutAfterChange($security, 'Email sign-in preference saved. Please sign in again.');
            }

            $form->addError(new FormError($error));
        }

        return $this->renderEditor($user, emailTwoFactor: $form);
    }

    #[\Override]
    public function checkPreAuth(UserInterface $user): void
    {
        if ($user instanceof User && $user->isDeleted()) {
            throw new CustomUserMessageAccountStatusException('Invalid credentials.');
        }
    }

    #[\Override]
    public function checkPostAuth(UserInterface $user, ?TokenInterface $token = null): void
    {
        $this->checkPreAuth($user);
    }

    #[AsEventListener]
    public function checkSessionCredentials(CheckRefreshedUserEvent $event): void
    {
        $current = $event->getRefreshedUser();
        $original = $event->getOriginalUser();
        if ($event->isUserChanged() || !$original instanceof User || !$current instanceof User) {
            return;
        }

        $token = $event->getToken();
        $currentCredentials = self::credentialFingerprint($current);
        // Older sessions only have a serialized user. Keep a separate snapshot
        // so reloading the managed entity later in the request cannot renew it.
        $savedCredentials = $token->hasAttribute(self::SESSION_CREDENTIALS)
            ? $token->getAttribute(self::SESSION_CREDENTIALS)
            : self::credentialFingerprint($original);
        if ($savedCredentials !== $currentCredentials) {
            $event->setUserChanged(true);

            return;
        }

        $token->setAttribute(self::SESSION_CREDENTIALS, $currentCredentials);
    }

    /** Symfony already compares the email address, so only the password needs a snapshot. */
    public static function credentialFingerprint(User $user): string
    {
        return hash('sha256', $user->password);
    }

    private function renderEditor(User $user, ?FormInterface $username = null, ?FormInterface $password = null, ?FormInterface $emailTwoFactor = null): Response
    {
        return $this->render('user/account_edit.html.twig', [
            'form' => $username ?? $this->usernameForm($user),
            'passwordForm' => $password ?? $this->passwordForm(new AccountPasswordDto()),
            'emailTwoFactorForm' => $emailTwoFactor ?? $this->emailTwoFactorForm(new EmailTwoFactorPreferenceDto($user->emailTwoFactorEnabled)),
        ]);
    }

    private function usernameForm(User $user): FormInterface
    {
        $details = new AccountDetailsDto();
        $details->username = $user->username;

        return $this->createForm(AccountDetailsDto::class, $details, [
            'action' => $this->generateUrl('app_account_edit'),
            'csrf_token_id' => 'account_details',
        ]);
    }

    /** @psalm-suppress InvalidArgument AsFormType classes are valid form types. */
    private function emailTwoFactorForm(EmailTwoFactorPreferenceDto $details): FormInterface
    {
        return $this->createForm(EmailTwoFactorPreferenceDto::class, $details, [
            'action' => $this->generateUrl('app_account_email_two_factor'),
            'csrf_token_id' => 'account_email_two_factor',
        ]);
    }

    private function passwordForm(AccountPasswordDto $details): FormInterface
    {
        return $this->createForm(AccountPasswordDto::class, $details, [
            'action' => $this->generateUrl('app_account_password'),
            'csrf_token_id' => 'account_password',
        ]);
    }

    private function keepCurrentSession(Request $request, User $user): Response
    {
        $token = $this->tokenStorage->getToken();
        if ($token !== null) {
            $token->setUser($user);
            $token->setAttribute(self::SESSION_CREDENTIALS, self::credentialFingerprint($user));
        }
        $request->getSession()->migrate(true);

        return $this->redirectToRoute('app_account_edit', status: Response::HTTP_SEE_OTHER);
    }

    private function signOutAfterChange(Security $security, string $message): Response
    {
        $logout = $security->logout(false);
        $this->addFlash('success', $message);
        $response = $this->redirectToRoute('app_login', status: Response::HTTP_SEE_OTHER);

        foreach ($logout?->headers->getCookies() ?? [] as $cookie) {
            $response->headers->setCookie($cookie);
        }

        return $response;
    }
}
