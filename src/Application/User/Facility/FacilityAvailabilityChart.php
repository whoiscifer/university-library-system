<?php

declare(strict_types=1);

namespace App\Application\User\Facility;

use App\Entity\Booking;
use App\Entity\Facility;
use App\Entity\FacilityType;
use DateTimeImmutable;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\EntityManagerInterface;

final readonly class FacilityAvailabilityChart
{
    public function __construct(private EntityManagerInterface $em, private FacilityAvailabilityService $availability)
    {
    }

    /** @return list<FacilityType> */
    public function types(bool $staff = false): array
    {
        $query = $this->em->createQueryBuilder()
            ->select('DISTINCT type')
            ->from(FacilityType::class, 'type')
            ->join('type.facilities', 'facility')
            ->where('facility.deletedAt IS NULL')
            ->orderBy('type.name', 'ASC');

        if (!$staff) {
            $query->andWhere('facility.status = :active')->setParameter('active', 'ACTIVE', Types::STRING);
        }

        return $query->getQuery()->getResult();
    }

    /**
     * @return array{
     *     hours: list<int>,
     *     rows: list<array{facility: Facility, bands: list<array{status: string, start: string, end: string, minutes: int, bookingStart: ?string, bookingEnd: ?string, bookingIds: list<int>}>}>
     * }
     */
    public function forDay(DateTimeImmutable $day, ?int $type, ?int $people, bool $staff = false): array
    {
        $query = $this->em->createQueryBuilder()
            ->select('facility', 'type')
            ->from(Facility::class, 'facility')
            ->join('facility.type', 'type')
            ->where('facility.deletedAt IS NULL')
            ->orderBy('type.name', 'ASC')
            ->addOrderBy('facility.name', 'ASC');

        if (!$staff) {
            $query->andWhere('facility.status = :active')->setParameter('active', 'ACTIVE', Types::STRING);
        }
        if ($type !== null) {
            $query->andWhere('type.id = :type')->setParameter('type', $type, Types::INTEGER);
        }
        if ($people !== null) {
            $query->andWhere('facility.capacity >= :people')->setParameter('people', $people, Types::INTEGER);
        }

        /** @var list<Facility> $facilities */
        $facilities = $query->getQuery()->getResult();
        $hours = [];
        $facilityIds = [];
        $firstHour = 8;
        $lastHour = 21;
        foreach ($facilities as $facility) {
            $facilityId = $facility->id;
            if ($facilityId === null) {
                continue;
            }

            $opening = $facility->status === 'ACTIVE' ? $this->availability->openingHours($facility, $day) : null;
            if ($staff || $opening) {
                $facilityIds[] = $facilityId;
            }
            if ($opening) {
                $hours[$facilityId] = $opening;
                $firstHour = min($firstHour, (int) $opening['opensAt']->format('G'));
                $closingHour = (int) $opening['closesAt']->format('G');
                $lastHour = max($lastHour, $closingHour + (int) ($opening['closesAt']->format('i') !== '00'));
            }
        }

        $start = $day->setTime($firstHour, 0);
        $end = $day->setTime($lastHour, 0);
        $now = new DateTimeImmutable('now', $day->getTimezone());
        $nextMinute = $now->setTime((int) $now->format('H'), (int) $now->format('i'))->modify('+1 minute');
        $bookings = $this->availability->bookingsForDay($facilityIds, $day);
        if ($staff) {
            $zone = $day->getTimezone();
            $dayEnd = $day->modify('+1 day');
            // Reservations are still visible after a room's schedule changes.
            foreach ($bookings as $roomBookings) {
                foreach ($roomBookings as $booking) {
                    $opens = max($day, $booking->startAt->setTimezone($zone));
                    $closes = min($dayEnd, $booking->endAt->setTimezone($zone));
                    $firstHour = min($firstHour, (int) $opens->format('G'));
                    $closingHour = $closes >= $dayEnd ? 24 : (int) $closes->format('G') + (int) ($closes->format('i:s') !== '00:00');
                    $lastHour = max($lastHour, $closingHour);
                }
            }
            $start = $day->modify("+$firstHour hours");
            $end = $day->modify("+$lastHour hours");
        }
        $rows = [];

        foreach ($facilities as $facility) {
            $bands = [];
            if ($staff) {
                $bands = $this->staffBands($start, $end, $hours[$facility->id] ?? [], $bookings[$facility->id] ?? [], $nextMinute);
            } elseif (isset($hours[$facility->id])) {
                ['opensAt' => $opensAt, 'closesAt' => $closesAt] = $hours[$facility->id];
                $this->addBand($bands, $start, $opensAt, 'closed');
                foreach ($this->availability->timeSlots($bookings[$facility->id] ?? [], $opensAt, $closesAt) as $slot) {
                    if ($slot['status'] === 'booked') {
                        $this->addBand($bands, $slot['start'], $slot['end'], 'booked');
                    } else {
                        $availableFrom = max($slot['start'], $nextMinute);
                        $this->addBand($bands, $slot['start'], min($availableFrom, $slot['end']), 'elapsed');
                        while ($availableFrom < $slot['end']) {
                            $nextHour = $availableFrom->setTime((int) $availableFrom->format('H'), 0)->modify('+1 hour');
                            $until = min($nextHour, $slot['end']);
                            $this->addBand($bands, $availableFrom, $until, 'available');
                            $availableFrom = $until;
                        }
                    }
                }
                $this->addBand($bands, $closesAt, $end, 'closed');
            } else {
                $this->addBand($bands, $start, $end, 'closed');
            }

            $rows[] = ['facility' => $facility, 'bands' => $bands];
        }

        return ['hours' => range($firstHour, $lastHour - 1), 'rows' => $rows];
    }

    /**
     * @param array{opensAt: DateTimeImmutable, closesAt: DateTimeImmutable}|array{} $opening
     * @param list<Booking> $bookings
     * @return list<array{status: string, start: string, end: string, minutes: int, bookingStart: ?string, bookingEnd: ?string, bookingIds: list<int>}>
     */
    private function staffBands(DateTimeImmutable $start, DateTimeImmutable $end, array $opening, array $bookings, DateTimeImmutable $nextMinute): array
    {
        $edges = [$start, $end, ...array_values($opening)];
        if ($opening && $nextMinute > $opening['opensAt'] && $nextMinute < $opening['closesAt']) {
            $edges[] = $nextMinute;
        }

        $reservations = [];
        foreach ($bookings as $booking) {
            $from = max($start, $booking->startAt->setTimezone($start->getTimezone()));
            $to = min($end, $booking->endAt->setTimezone($start->getTimezone()));
            if ($from >= $to || $booking->id === null) {
                continue;
            }
            $reservations[$booking->id] = [$from, $to];
            array_push($edges, $from, $to);
        }
        sort($edges);

        $bands = [];
        $periods = [];
        for ($index = 1, $count = count($edges); $index < $count; ++$index) {
            $from = $edges[$index - 1];
            $to = $edges[$index];
            if ($from >= $to) {
                continue;
            }
            $ids = array_keys(array_filter($reservations, static fn (array $reservation): bool => $reservation[0] < $to && $reservation[1] > $from));
            $status = match (true) {
                $ids !== [] => 'booked',
                !$opening || $from < $opening['opensAt'] || $from >= $opening['closesAt'] => 'closed',
                $from < $nextMinute => 'elapsed',
                default => 'available',
            };

            $last = array_key_last($periods);
            if ($last !== null && $periods[$last]['status'] === $status && $periods[$last]['ids'] === $ids) {
                $periods[$last]['end'] = $to;
            } else {
                $periods[] = ['start' => $from, 'end' => $to, 'status' => $status, 'ids' => $ids];
            }
        }

        foreach ($periods as $period) {
            $this->addBand($bands, $period['start'], $period['end'], $period['status'], $period['ids']);
        }

        return $bands;
    }

    /**
     * @param list<array{status: string, start: string, end: string, minutes: int, bookingStart: ?string, bookingEnd: ?string, bookingIds: list<int>}> $bands
     * @param list<int> $ids
     */
    private function addBand(array &$bands, DateTimeImmutable $start, DateTimeImmutable $end, string $status, array $ids = []): void
    {
        // Older bookings can contain seconds. Round shared boundaries consistently for the minute-based display.
        $minutes = intdiv($end->getTimestamp(), 60) - intdiv($start->getTimestamp(), 60);
        if ($minutes <= 0) {
            return;
        }

        $bookingStart = $start->format('s') === '00' ? $start : $start->modify('+1 minute');
        $canBook = $status === 'available' && $bookingStart->format('H:i') < $end->format('H:i');
        $bands[] = [
            'status' => $status,
            'start' => $start->format('H:i'),
            'end' => $end->format('H:i') === '00:00' ? '24:00' : $end->format('H:i'),
            'minutes' => $minutes,
            'bookingStart' => $canBook ? $bookingStart->format('H:i') : null,
            'bookingEnd' => $canBook ? $end->format('H:i') : null,
            'bookingIds' => $ids,
        ];
    }
}
