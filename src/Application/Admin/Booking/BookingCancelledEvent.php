<?php

declare(strict_types=1);

namespace App\Application\Admin\Booking;

use App\Entity\Booking;
use LogicException;
use Symfony\Contracts\EventDispatcher\Event;

final class BookingCancelledEvent extends Event
{
    public readonly int $bookingId;

    public function __construct(public readonly Booking $booking)
    {
        $this->bookingId = $booking->id ?? throw new LogicException('The booking must be saved before publishing.');
    }
}
