<?php

declare(strict_types=1);

namespace App\Application\User\Booking;

use App\Entity\Booking;
use LogicException;
use Symfony\Contracts\EventDispatcher\Event;

final class BookingCreatedEvent extends Event
{
    public readonly int $bookingId;

    public function __construct(public readonly Booking $booking)
    {
        $this->bookingId = $booking->id ?? throw new LogicException('The booking must be saved before publishing.');
    }
}
