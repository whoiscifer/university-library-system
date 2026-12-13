<?php

declare(strict_types=1);

namespace App\Application\Admin\Booking;

use App\Entity\Booking;
use Doctrine\ORM\QueryBuilder;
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
        private UrlGeneratorInterface $urlGenerator,
        #[Autowire('%app.timezone%')] private string $timezone,
    ) {
    }

    #[Override]
    public function configure(DataTable $dataTable, array $options): void
    {
        $dataTable
            ->add('id', TextColumn::class, ['label' => 'ID', 'render' => $this->GenerateLink(...)])
            ->add('name', TextColumn::class, ['label' => 'Facility', 'field' => 'facility.name'])
            ->add('username', TextColumn::class, ['label' => 'Booked by', 'field' => 'user.username'])
            ->add('startAt', DateTimeColumn::class, [
                'label' => 'Start time',
                'format' => 'd M Y H:i',
                'viewTimezone' => $this->timezone,
                'globalSearchable' => false,
            ])
            ->add('endAt', DateTimeColumn::class, [
                'label' => 'End time',
                'format' => 'd M Y H:i',
                'viewTimezone' => $this->timezone,
                'globalSearchable' => false,
            ])
            ->add('status', TextColumn::class, [
                'label' => 'Status',
                'data' => static fn (Booking $booking): string => $booking->getStatus()->label(),
                'render' => static fn (string $status): string => sprintf(
                    '<span class="facility-admin-status%s">%s</span>',
                    $status === 'Booked' ? ' facility-slot-booked' : '',
                    $status,
                ),
            ])
            ->createAdapter(ORMAdapter::class, [
                'entity' => Booking::class,
                'query' => [
                    static function (QueryBuilder $builder): void {
                        $builder
                            ->select('booking', 'facility', 'user')
                            ->from(Booking::class, 'booking')
                            ->join('booking.facility', 'facility')
                            ->join('booking.user', 'user');
                    },
                ],
                'criteria' => [new SearchCriteriaProvider()],
            ]);
    }

    private function GenerateLink(string $id): string
    {
        $href = $this->urlGenerator->generate('app_admin_booking_view', ['id' => $id]);

        return "<a class='facility-admin-id stretched-link' href='$href'>#$id</a>";
    }
}
