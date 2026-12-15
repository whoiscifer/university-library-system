<?php

declare(strict_types=1);

namespace App\Application\User\Booking;

use DateTimeImmutable;
use DateTimeZone;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Email;
use Symfony\Component\Mime\Exception\RfcComplianceException;

final readonly class LogBookingCreation
{
    public function __construct(
        #[Autowire(service: 'monolog.logger.booking_audit')]
        private LoggerInterface $logger,
        private MailerInterface $mailer,
        #[Autowire(env: 'MAILER_MAIN_EMAIL')]
        private string $sender,
        #[Autowire('%env(default::FACILITY_BOOKING_STAFF_EMAIL)%')]
        private ?string $staffEmail,
        #[Autowire('%app.timezone%')]
        private string $timezone,
    ) {
    }

    public function __invoke(BookingCreatedEvent $event): void
    {
        $booking = $event->booking;
        $zone = new DateTimeZone($this->timezone);
        $start = $booking->startAt->setTimezone($zone);
        $end = $booking->endAt->setTimezone($zone);
        $createdAt = DateTimeImmutable::createFromInterface($booking->getCreatedAt() ?? new DateTimeImmutable())->setTimezone($zone);
        $this->logger->info('Booking created.', [
            'booking_id' => $event->bookingId,
            'facility_id' => $booking->facility->id,
            'booking_owner_id' => $booking->user->id,
            'actor_id' => $booking->user->id,
            'occurred_at' => $createdAt->format(DATE_ATOM),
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

        $subject = sprintf('Library booking #%d confirmed', $event->bookingId);
        $this->send($event->bookingId, $booking->user->email, $subject, "Your reservation is confirmed. Keep this email as your booking receipt.\n\n".$details);
        foreach ($booking->attendeeEmails as $guest) {
            $this->send($event->bookingId, $guest, $subject, "You are listed as a guest for this confirmed reservation.\n\n".$details);
        }
        if ($this->staffEmail !== null) {
            $this->send(
                $event->bookingId,
                $this->staffEmail,
                sprintf('[Facility operations] Booking #%d confirmed', $event->bookingId),
                sprintf(
                    "Please have this room open and ready for the confirmed reservation.\n\n%s\n\nBooked by %s (member #%d) on %s.",
                    $details,
                    $booking->user->username,
                    $booking->user->id,
                    $createdAt->format('j M Y, H:i T'),
                ),
            );
        }
    }

    private function send(int $bookingId, string $recipient, string $subject, string $body): void
    {
        try {
            $this->mailer->send((new Email())->from($this->sender)->to($recipient)->subject($subject)->text($body));
        } catch (TransportExceptionInterface|RfcComplianceException $exception) {
            $this->logger->warning('Unable to send a booking confirmation email.', [
                'booking_id' => $bookingId,
                'exception_type' => $exception::class,
            ]);
        }
    }
}
