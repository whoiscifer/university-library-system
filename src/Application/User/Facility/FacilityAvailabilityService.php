<?php

declare(strict_types=1);

namespace App\Application\User\Facility;

use App\Application\Admin\Facility\FacilityICalendarUtils;
use App\Entity\Booking;
use App\Entity\Facility;
use DateTimeImmutable;
use DateTimeZone;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\QueryBuilder;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

final readonly class FacilityAvailabilityService
{
    private DateTimeZone $zone;

    public function __construct(
        private EntityManagerInterface $em,
        private FacilityICalendarUtils $calendar,
        #[Autowire('%app.timezone%')] string $timezone,
    ) {
        $this->zone = new DateTimeZone($timezone);
    }

    public function parseDate(string $value): ?DateTimeImmutable
    {
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/D', $value)) {
            return null;
        }

        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value, $this->zone);

        return $date && $date->format('Y-m-d') === $value ? $date : null;
    }

    public function getTimezoneLabel(): string
    {
        return str_replace('_', ' ', $this->zone->getName());
    }

    public function today(): DateTimeImmutable
    {
        return new DateTimeImmutable('today', $this->zone);
    }

    /**
     * An empty array represents a closed day. Null represents a missing or unreadable schedule.
     *
     * @return array{opensAt: DateTimeImmutable, closesAt: DateTimeImmutable}|array{}|null
     */
    public function openingHours(Facility $facility, DateTimeImmutable $date): ?array
    {
        $schedule = $this->calendar->readICal($facility->iCalEvent);
        if ($schedule === null || $schedule->weekStart === null) {
            return null;
        }

        $date = $date->setTimezone($this->zone)->setTime(0, 0);
        $weekStart = new DateTimeImmutable($schedule->weekStart->format('Y-m-d'), $this->zone);
        $periodEnd = $weekStart->modify("+{$schedule->repeatWeeks} weeks");
        $day = $date->format('Y-m-d');
        $isExcluded = array_any($schedule->excludedDates, static fn (DateTimeImmutable $excluded): bool => $excluded->format('Y-m-d') === $day);
        if ($date < $weekStart || $date >= $periodEnd || $isExcluded) {
            return [];
        }

        $hours = $schedule->operatingHours[$date->format('l')];
        if ($hours['opensAt'] === null || $hours['closesAt'] === null) {
            return [];
        }

        $opensAt = new DateTimeImmutable($day.' '.$hours['opensAt']->format('H:i'), $this->zone);
        $closesAt = new DateTimeImmutable($day.' '.$hours['closesAt']->format('H:i'), $this->zone);

        return $opensAt < $closesAt ? ['opensAt' => $opensAt, 'closesAt' => $closesAt] : null;
    }

    public function hasBookingDuring(Facility $facility, DateTimeImmutable $startAt, DateTimeImmutable $endAt): bool
    {
        return $this->overlappingBookings($startAt, $endAt, $facility)
            ->select('booking.id')
            ->setMaxResults(1)
            ->getQuery()
            ->getScalarResult() !== [];
    }

    /** @return list<array{start: DateTimeImmutable, end: DateTimeImmutable, status: 'available'|'booked'}> */
    public function duringOpeningHours(Facility $facility, DateTimeImmutable $opensAt, DateTimeImmutable $closesAt): array
    {
        /** @var list<Booking> $bookings */
        $bookings = $this->overlappingBookings($opensAt, $closesAt, $facility)
            ->select('booking')
            ->orderBy('booking.startAt', 'ASC')
            ->getQuery()
            ->getResult();

        return $this->timeSlots($bookings, $opensAt, $closesAt);
    }

    /**
     * @param list<int> $ids
     * @return array<int, list<Booking>>
     */
    public function bookingsForDay(array $ids, DateTimeImmutable $day): array
    {
        if ($ids === []) {
            return [];
        }

        $bookings = $this->overlappingBookings($day, $day->modify('+1 day'))
            ->select('booking', 'IDENTITY(booking.facility) AS facilityId')
            ->andWhere('booking.facility IN (:facilities)')
            ->setParameter('facilities', $ids, ArrayParameterType::INTEGER)
            ->orderBy('booking.startAt', 'ASC')
            ->getQuery()
            ->getResult();

        $byFacility = [];
        foreach ($bookings as $row) {
            $byFacility[$row['facilityId']][] = $row[0];
        }

        return $byFacility;
    }

    /**
     * @param list<Booking> $bookings
     * @return list<array{start: DateTimeImmutable, end: DateTimeImmutable, status: 'available'|'booked'}>
     */
    public function timeSlots(array $bookings, DateTimeImmutable $opensAt, DateTimeImmutable $closesAt): array
    {
        $slots = [];
        $cursor = $opensAt;
        $displayZone = $opensAt->getTimezone();
        foreach ($bookings as $booking) {
            $start = max($opensAt, $booking->startAt->setTimezone($displayZone));
            $end = min($closesAt, $booking->endAt->setTimezone($displayZone));
            if ($end <= $start || $end <= $cursor) {
                continue;
            }

            if ($start > $cursor) {
                $slots[] = ['start' => $cursor, 'end' => $start, 'status' => 'available'];
            }

            $last = array_key_last($slots);
            if ($last !== null && $slots[$last]['status'] === 'booked') {
                $slots[$last]['end'] = $end;
            } else {
                $slots[] = ['start' => $start, 'end' => $end, 'status' => 'booked'];
            }
            $cursor = $end;
        }

        if ($cursor < $closesAt) {
            $slots[] = ['start' => $cursor, 'end' => $closesAt, 'status' => 'available'];
        }

        return $slots;
    }

    private function overlappingBookings(DateTimeImmutable $startAt, DateTimeImmutable $endAt, ?Facility $facility = null): QueryBuilder
    {
        // Doctrine hydrates the timezone-less booking columns in PHP's default timezone.
        $storageZone = new DateTimeZone(date_default_timezone_get());

        $query = $this->em->createQueryBuilder()
            ->from(Booking::class, 'booking')
            ->where('booking.deletedAt IS NULL')
            ->andWhere('booking.startAt < :endAt')
            ->andWhere('booking.endAt > :startAt')
            ->setParameter('startAt', $startAt->setTimezone($storageZone), Types::DATETIME_IMMUTABLE)
            ->setParameter('endAt', $endAt->setTimezone($storageZone), Types::DATETIME_IMMUTABLE);

        if ($facility !== null) {
            $query->andWhere('booking.facility = :facilityId')
                ->setParameter('facilityId', $facility->id, Types::INTEGER);
        }

        return $query;
    }
}
