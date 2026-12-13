<?php

declare(strict_types=1);

namespace App\Application\Admin\Facility;

use App\Entity\Facility;
use Doctrine\ORM\QueryBuilder;
use Omines\DataTablesBundle\Adapter\Doctrine\ORM\SearchCriteriaProvider;
use Omines\DataTablesBundle\Adapter\Doctrine\ORMAdapter;
use Omines\DataTablesBundle\Column\TextColumn;
use Omines\DataTablesBundle\DataTable;
use Omines\DataTablesBundle\DataTableTypeInterface;
use Override;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/**
 * @api
 */
final readonly class FacilityTableType implements DataTableTypeInterface
{
    public function __construct(
        private UrlGeneratorInterface $urlGenerator,
    )
    {
    }

    public function GenerateLink(int $value): string
    {
        $href = $this->urlGenerator->generate('app_admin_facility_view', ['id' => $value]);

        return "<a class='facility-admin-id stretched-link' href='$href' aria-label='View facility #$value'>#$value</a>";
    }

    #[Override]
    public function configure(DataTable $dataTable, array $options): void
    {
        $dataTable
            ->add('id', TextColumn::class, [
                'label' => 'ID',
                'render' => [$this, 'GenerateLink']
            ])
            ->add('name', TextColumn::class, [
                'label' => 'Name',
                'className' => 'facility-admin-name',
            ])
            ->add('facilityType', TextColumn::class, [
                'label' => 'Type',
                'field' => 'facilityType.name',
            ])
            ->add('capacity', TextColumn::class, [
                'label' => 'Capacity',
                'globalSearchable' => false,
            ])
            ->add('status', TextColumn::class, [
                'label' => 'Status',
                'globalSearchable' => false,
                'render' => static fn (string $status): string => sprintf(
                    '<span class="facility-admin-status%s">%s</span>',
                    $status === 'ACTIVE' ? ' facility-admin-status-active' : '',
                    ucfirst(strtolower($status)),
                ),
            ])
            ->createAdapter(ORMAdapter::class, [
                'entity' => Facility::class,
                'query' => [
                    function (QueryBuilder $builder) {
                        $builder
                            ->select('facility', 'facilityType')
                            ->from(Facility::class, 'facility')
                            ->join('facility.type', 'facilityType')
                            ->andWhere('facility.deletedAt IS NULL');
                    },
                ],
                'criteria' => [new SearchCriteriaProvider()],
            ]);
    }

}
