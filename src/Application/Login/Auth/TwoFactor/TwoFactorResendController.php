<?php

declare(strict_types=1);

namespace App\Application\Login\Auth\TwoFactor;

use App\Entity\User;
use Scheb\TwoFactorBundle\Security\TwoFactor\Provider\Email\Generator\CodeGeneratorInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsCsrfTokenValid;
use Symfony\Component\Security\Http\Attribute\IsGranted;

final class TwoFactorResendController extends AbstractController
{
    #[Route('/2fa/resend', name: 'app_2fa_resend', methods: ['POST'])]
    #[IsGranted('IS_AUTHENTICATED_2FA_IN_PROGRESS')]
    #[IsCsrfTokenValid('resend_2fa', tokenKey: '_csrf_token')]
    public function __invoke(#[CurrentUser] User $user, CodeGeneratorInterface $codes): Response
    {
        if (!$user->isEmailAuthEnabled()) {
            throw $this->createNotFoundException();
        }

        if ($user->getEmailAuthResendDelay() > 0) {
            $this->addFlash('two_factor_error', 'Please wait 30 seconds before requesting another code.');
        } else {
            try {
                $codes->generateAndSend($user);
                $this->addFlash('two_factor', 'New code sent. Your previous code no longer works.');
            } catch (TransportExceptionInterface) {
                $this->addFlash('two_factor_error', 'The code could not be sent. Please try again in 30 seconds.');
            }
        }

        return $this->redirectToRoute('2fa_login', status: Response::HTTP_SEE_OTHER);
    }
}
