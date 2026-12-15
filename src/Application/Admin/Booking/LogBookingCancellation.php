<?php

declare(strict_types=1);

namespace App\Application\Admin\Booking;

use App\Entity\User;
use DateTimeImmutable;
use DateTimeZone;
use Psr\Log\LoggerInterface;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Email;
use Symfony\Component\Mime\Exception\RfcComplianceException;

final readonly class LogBookingCancellation
{
    public function __construct(
        #[Autowire(service: 'monolog.logger.booking_audit')]
        private LoggerInterface $logger,
        private MailerInterface $mailer,
        private Security $security,
        #[Autowire(env: 'MAILER_MAIN_EMAIL')]
        private string $sender,
        #[Autowire('%env(default::FACILITY_BOOKING_STAFF_EMAIL)%')]
        private ?string $staffEmail,
        #[Autowire('%app.timezone%')]
        private string $timezone,
    ) {
    }

    public function __invoke(BookingCancelledEvent $event): void
    {
        $booking = $event->booking;
        $user = $this->security->getUser();
        $actor = $user instanceof User ? $user : null;
        $zone = new DateTimeZone($this->timezone);
        $start = $booking->startAt->setTimezone($zone);
        $end = $booking->endAt->setTimezone($zone);
        $cancelledAt = DateTimeImmutable::createFromInterface($booking->getDeletedAt() ?? new DateTimeImmutable())->setTimezone($zone);
        $this->logger->info('Booking cancelled.', [
            'booking_id' => $event->bookingId,
            'facility_id' => $booking->facility->id,
            'booking_owner_id' => $booking->user->id,
            'actor_id' => $actor?->id,
            'occurred_at' => $cancelledAt->format(DATE_ATOM),
            'starts_at' => $start->format(DATE_ATOM),
            'ends_at' => $end->format(DATE_ATOM),
        ]);

        $endFormat = $start->format('Y-m-d') === $end->format('Y-m-d') ? 'H:i' : 'j M Y, H:i';
        $details = sprintf(
            "Library booking #%d\n%s\n%s to %s (%s)",
            $event->bookingId,
            $booking->facility->name,
            $start->format('j M Y, H:i'),
            $end->format($endFormat),
            $this->timezone,
        );

        $subject = sprintf('Library booking #%d cancelled', $event->bookingId);
        $this->send($event->bookingId, $booking->user->email, $subject, "Your reservation has been cancelled. Keep this email as confirmation.\n\n".$details);
        foreach ($booking->attendeeEmails as $guest) {
            $this->send($event->bookingId, $guest, $subject, "The reservation you were invited to has been cancelled.\n\n".$details);
        }
        if ($this->staffEmail !== null) {
            $operator = $actor !== null ? sprintf('%s (account #%d)', $actor->username, $actor->id) : 'the system';
            $this->send(
                $event->bookingId,
                $this->staffEmail,
                sprintf('[Facility operations] Booking #%d cancelled', $event->bookingId),
                sprintf(
                    "This reservation was cancelled and its slot has been released. Cancel any preparation arranged for this booking.\n\n%s\n\nOriginally booked by %s (member #%d).\nCancelled by %s on %s.",
                    $details,
                    $booking->user->username,
                    $booking->user->id,
                    $operator,
                    $cancelledAt->format('j M Y, H:i T'),
                ),
            );
        }
    }

    private function send(int $bookingId, string $recipient, string $subject, string $body): void
    {
        try {
            $this->mailer->send((new Email())->from($this->sender)->to($recipient)->subject($subject)->text($body));
        } catch (TransportExceptionInterface|RfcComplianceException $exception) {
            $this->logger->warning('Unable to send a booking cancellation email.', [
                'booking_id' => $bookingId,
                'exception_type' => $exception::class,
            ]);
        }
    }
}
