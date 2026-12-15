<?php

declare(strict_types=1);

namespace App\Application\Login\Auth\EmailAuth;

use App\Application\User\Account\AccountEmail;
use App\Entity\User;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Form\FormError;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsCsrfTokenValid;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/profile/email')]
#[IsGranted('IS_AUTHENTICATED_FULLY')]
final class EmailVerificationController extends AbstractController
{
    public function __construct(private readonly AccountEmail $accountEmail)
    {
    }

    #[Route('', name: 'app_change_email', methods: ['POST'])]
    public function change(Request $request, #[CurrentUser] User $user): Response
    {
        $form = $this->createForm(AccountEmailType::class)->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $email = $form->get('email')->getData();
            try {
                if (strcasecmp($user->email, $email) === 0) {
                    $form->get('email')->addError(new FormError('Enter an email address different from your current one.'));
                } elseif ($this->accountEmail->change($user, $email)) {
                    $request->getSession()->migrate(true);
                    $this->addFlash('account_email', 'Email address updated. Verify it to use password recovery.');
                    $this->sendVerificationLink($user);

                    return $this->redirectToRoute('app_profile', status: Response::HTTP_SEE_OTHER);
                } else {
                    $form->addError(new FormError('Your account changed. Sign in again and retry.'));
                }
            } catch (UniqueConstraintViolationException) {
                $form->get('email')->addError(new FormError('This email address is already in use.'));
            }
        }

        return $this->render('user/profile.html.twig', [
            'user' => $user,
            'emailForm' => $form,
            'resendDelay' => $this->accountEmail->resendDelay($user),
        ]);
    }

    #[Route('/verify', name: 'app_verify_email', methods: ['GET'])]
    public function verify(Request $request, #[CurrentUser] User $user): Response
    {
        if (!$this->accountEmail->verify($user, $request)) {
            return new Response(
                'This verification link is invalid, has expired, or has already been used.',
                Response::HTTP_BAD_REQUEST,
                ['Cache-Control' => 'no-store'],
            );
        }

        $this->addFlash('account_email', 'Your email address is verified.');

        return $this->redirectToRoute('app_profile', status: Response::HTTP_SEE_OTHER);
    }

    #[Route('/resend', name: 'app_resend_verification', methods: ['POST'])]
    #[IsCsrfTokenValid('resend_verification', tokenKey: '_csrf_token')]
    public function resend(#[CurrentUser] User $user): Response
    {
        if (!$user->emailVerified) {
            $this->sendVerificationLink($user);
        }

        return $this->redirectToRoute('app_profile', status: Response::HTTP_SEE_OTHER);
    }

    private function sendVerificationLink(User $user): void
    {
        try {
            if ($this->accountEmail->sendVerificationLink($user)) {
                $this->addFlash('account_email', 'Verification link sent. Check your email.');
            } else {
                $this->addFlash('account_email_error', 'Please wait 30 seconds before requesting another verification link.');
            }
        } catch (TransportExceptionInterface) {
            $this->addFlash('account_email_error', 'The verification email could not be sent. Request a new link from your profile.');
        }
    }
}
