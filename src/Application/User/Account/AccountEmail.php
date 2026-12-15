<?php

declare(strict_types=1);

namespace App\Application\User\Account;

use App\Entity\User;
use App\Repository\ResetPasswordRequestRepository;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bridge\Twig\Mime\TemplatedEmail;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;
use SymfonyCasts\Bundle\VerifyEmail\Exception\VerifyEmailExceptionInterface;
use SymfonyCasts\Bundle\VerifyEmail\VerifyEmailHelperInterface;

final readonly class AccountEmail
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private ResetPasswordRequestRepository $resetRequests,
        private VerifyEmailHelperInterface $verification,
        private MailerInterface $mailer,
        #[Autowire(service: 'limiter.email_verification')]
        private RateLimiterFactoryInterface $limiter,
        #[Autowire(env: 'MAILER_ACCOUNT_EMAIL')]
        private string $sender,
    ) {
    }

    public function change(User $user, string $email): bool
    {
        return $this->entityManager->getConnection()->transactional(function () use ($user, $email): bool {
            $updated = $this->entityManager->createQuery(
                'UPDATE App\Entity\User u SET u.email = :email, u.emailVerified = false, u.updatedAt = :now
                 WHERE u.id = :id AND u.email = :currentEmail AND u.password = :password AND u.deletedAt IS NULL',
            )->setParameters([
                'id' => $user->id,
                'email' => $email,
                'now' => new \DateTime(),
                'currentEmail' => $user->email,
                'password' => $user->password,
            ])->execute();

            if ($updated !== 1) {
                return false;
            }

            $this->resetRequests->removeRequests($user);
            $this->entityManager->refresh($user);

            return true;
        });
    }

    public function sendVerificationLink(User $user): bool
    {
        if (!$this->limiter->create((string) $user->id)->consume()->isAccepted()) {
            return false;
        }

        $signature = $this->verification->generateSignature('app_verify_email', (string) $user->id, $user->email);
        $this->mailer->send((new TemplatedEmail())
            ->from($this->sender)
            ->to($user->email)
            ->subject('Verify your library account email')
            ->text("Verify the email address for your library account.\n\n".$signature->getSignedUrl())
            ->htmlTemplate('email/verify_email.html.twig')
            ->context([
                'username' => $user->username,
                'signedUrl' => $signature->getSignedUrl(),
                'expirationKey' => $signature->getExpirationMessageKey(),
                'expirationData' => $signature->getExpirationMessageData(),
            ]));

        return true;
    }

    /** Seconds left before another verification link may be emailed. */
    public function resendDelay(User $user): int
    {
        // Consuming zero tokens reads the limit without using it.
        $availableAt = $this->limiter->create((string) $user->id)->consume(0)->getRetryAfter();

        return max(0, (int) floor($availableAt->getTimestamp() - microtime(true)));
    }

    public function verify(User $user, Request $request): bool
    {
        return $this->entityManager->wrapInTransaction(function (EntityManagerInterface $entityManager) use ($user, $request): bool {
            $entityManager->refresh($user, LockMode::PESSIMISTIC_WRITE);
            if ($user->emailVerified || $user->getDeletedAt() !== null) {
                return false;
            }

            try {
                $this->verification->validateEmailConfirmationFromRequest($request, (string) $user->id, $user->email);
            } catch (VerifyEmailExceptionInterface) {
                return false;
            }

            $user->emailVerified = true;

            return true;
        });
    }
}
