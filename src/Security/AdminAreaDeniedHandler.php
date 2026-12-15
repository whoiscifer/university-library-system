<?php

declare(strict_types=1);

namespace App\Security;

use App\Security\Voter\UserManagementVoter;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\ErrorHandler\ErrorRenderer\ErrorRendererInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;
use Symfony\Component\Security\Http\Authorization\AccessDeniedHandlerInterface;

/** Answers students and lecturers who open an admin page with a 404. Every other refusal stays a 403. */
final readonly class AdminAreaDeniedHandler implements AccessDeniedHandlerInterface
{
    public function __construct(
        private Security $security,
        #[Autowire(service: 'error_renderer')]
        private ErrorRendererInterface $errorRenderer,
    ) {
    }

    #[\Override]
    public function handle(Request $request, AccessDeniedException $accessDeniedException): ?Response
    {
        if (preg_match('#^/admin(/|$)#', $request->getPathInfo()) !== 1
            || $this->security->isGranted(UserManagementVoter::ADMIN_AREA_ACCESS)) {
            return null;
        }

        $error = $this->errorRenderer->render(new NotFoundHttpException('Page not found.'));

        return new Response($error->getAsString(), $error->getStatusCode(), $error->getHeaders());
    }
}
