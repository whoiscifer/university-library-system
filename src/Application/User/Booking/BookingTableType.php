<?php

declare(strict_types=1);

namespace App\Application\User\Booking;

use App\Entity\Booking;
use DateTimeImmutable;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\QueryBuilder;
use InvalidArgumentException;
use Omines\DataTablesBundle\Adapter\Doctrine\ORM\SearchCriteriaProvider;
use Omines\DataTablesBundle\Adapter\Doctrine\ORMAdapter;
use Omines\DataTablesBundle\Column\DateTimeColumn;
use Omines\DataTablesBundle\Column\TextColumn;
use Omines\DataTablesBundle\DataTable;
use Omines\DataTablesBundle\DataTableTypeInterface;
use Override;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

final readonly class BookingTableType implements DataTableTypeInterface
{
    public function __construct(
        #[Autowire('%app.timezone%')] private string $timezone,
        private UrlGeneratorInterface $urlGenerator,
    ) {
    }

    #[Override]
    public function configure(DataTable $dataTable, array $options): void
    {
        $ownerId = $options['ownerId'] ?? null;
        if (!is_int($ownerId)) {
            throw new InvalidArgumentException('Booking history requires an owner ID.');
        }
        $history = ($options['history'] ?? false) === true;

        $dateOptions = [
            'format' => 'd M Y H:i',
            'viewTimezone' => $this->timezone,
            'globalSearchable' => false,
        ];
        $dataTable
            ->add('id', TextColumn::class, ['label' => 'Booking ID', 'render' => $this->GenerateLink(...)])
            ->add('name', TextColumn::class, ['label' => 'Facility', 'field' => 'facility.name'])
            ->add('startAt', DateTimeColumn::class, ['label' => 'Start time'] + $dateOptions)
            ->add('endAt', DateTimeColumn::class, ['label' => 'End time'] + $dateOptions)
            ->add('status', TextColumn::class, [
                'label' => 'Status',
                'data' => static fn (Booking $booking): string => $booking->getStatus()->label(),
            ])
            ->addOrderBy('startAt', $history ? DataTable::SORT_DESCENDING : DataTable::SORT_ASCENDING)
            ->createAdapter(ORMAdapter::class, [
                'entity' => Booking::class,
                'query' => [
                    static function (QueryBuilder $builder) use ($ownerId, $history): void {
                        $builder
                            ->select('booking', 'facility')
                            ->from(Booking::class, 'booking')
                            ->join('booking.facility', 'facility')
                            ->where('booking.user = :ownerId')
                            ->andWhere($history
                                ? '(booking.deletedAt IS NOT NULL OR booking.endAt <= :now)'
                                : '(booking.deletedAt IS NULL AND booking.endAt > :now)')
                            ->setParameter('ownerId', $ownerId, Types::INTEGER)
                            ->setParameter('now', new DateTimeImmutable(), Types::DATETIME_IMMUTABLE);
                    },
                    new SearchCriteriaProvider(),
                ],
            ]);
    }

    private function GenerateLink(string $id): string
    {
        $href = $this->urlGenerator->generate('app_booking_view', ['id' => $id]);

        return "<a class='stretched-link theme-inverse underline-opacity-20 hover:underline-opacity-100' href='$href'>#$id</a>";
    }
}
