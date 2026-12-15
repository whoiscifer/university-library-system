<?php

declare(strict_types=1);

namespace App\Application\Login\Auth;

use App\Security\Voter\UserManagementVoter;
use LogicException;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Authentication\AuthenticationUtils;
use Symfony\Component\Security\Http\Event\LoginSuccessEvent;

class LoginController extends AbstractController
{
    #[Route(path: '/login', name: 'app_login')]
    public function login(AuthenticationUtils $authenticationUtils): Response
    {
        // get the login error if there is one
        $error = $authenticationUtils->getLastAuthenticationError();

        // last username entered by the user
        $lastUsername = $authenticationUtils->getLastUsername();

        return $this->render('login/login.html.twig', [
            'last_username' => $lastUsername,
            'error' => $error,
        ]);
    }

    #[Route(path: '/logout', name: 'app_logout', methods: ['POST'])]
    public function logout(): void
    {
        throw new LogicException('This method can be blank - it will be intercepted by the logout key on your firewall.');
    }

    /** Staff and admins start on the admin home page, unless they were on their way to another page. */
    #[AsEventListener]
    public function startStaffOnAdminHome(LoginSuccessEvent $event): void
    {
        $response = $event->getResponse();
        if ($response instanceof RedirectResponse
            && parse_url($response->getTargetUrl(), PHP_URL_PATH) === $this->generateUrl('app_home')
            && $this->isGranted(UserManagementVoter::ADMIN_AREA_ACCESS)) {
            $response->setTargetUrl($this->generateUrl('app_admin_home'));
        }
    }
}
