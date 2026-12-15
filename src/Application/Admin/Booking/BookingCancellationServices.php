<?php

declare(strict_types=1);

namespace App\Application\Admin\Booking;

use App\Entity\Booking;
use App\EventHub;
use DateTime;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;

final readonly class BookingCancellationServices
{
    public function __construct(
        private EntityManagerInterface $em,
        private EventHub $eventHub,
    ) {
    }

    public function cancel(Booking $booking): bool
    {
        $changed = $this->em->wrapInTransaction(function () use ($booking): bool {
            // Another request may have cancelled this booking since the controller loaded it.
            $this->em->refresh($booking, LockMode::PESSIMISTIC_WRITE);
            if ($booking->isCancelled()) {
                return false;
            }

            $booking->setDeletedAt(new DateTime());

            return true;
        });

        if ($changed) {
            $this->eventHub->publish(new BookingCancelledEvent($booking));
        }

        return $changed;
    }
}
