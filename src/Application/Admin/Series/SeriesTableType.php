<?php

declare(strict_types=1);

namespace App\Application\Admin\Series;

use App\Entity\Book\Series;
use App\Infrastructure\GroupedByORMAdapter;
use Doctrine\ORM\QueryBuilder;
use Omines\DataTablesBundle\Adapter\Doctrine\ORM\SearchCriteriaProvider;
use Omines\DataTablesBundle\Adapter\Doctrine\ORMAdapter;
use Omines\DataTablesBundle\Column\DateTimeColumn;
use Omines\DataTablesBundle\Column\NumberColumn;
use Omines\DataTablesBundle\Column\TextColumn;
use Omines\DataTablesBundle\DataTable;
use Omines\DataTablesBundle\DataTableTypeInterface;
use Override;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/**
 * @api
 */
final readonly class SeriesTableType implements DataTableTypeInterface
{
    public function __construct(
        private UrlGeneratorInterface $urlGenerator,
    )
    {
    }

    public function GenerateLink(int $value): string
    {
        $href = $this->urlGenerator->generate('app_admin_series', ['id' => $value]);

        return "<a class='stretched-link theme-inverse underline-opacity-20 hover:underline-opacity-100' href='$href'>#$value</a>";
    }

    #[Override]
    public function configure(DataTable $dataTable, array $options): void
    {
        $dataTable
            ->add('id', TextColumn::class, ['propertyPath' => '[0].id', 'label' => 'ID', 'render' => [$this, 'GenerateLink']])
            ->add('name', TextColumn::class, ['propertyPath' => '[0].aliasSet.primary.alias.name', 'label' => 'Publisher', 'field' => 'alias.name'])
            ->add('works', NumberColumn::class, ['propertyPath' => '[worksWritten]', 'label' => 'Works', 'field' => null, 'globalSearchable' => false])
            ->add('updatedAt', DateTimeColumn::class, ['label' => 'Updated', 'format' => 'd M Y, H:i:s', 'globalSearchable' => false])
            ->add('createdAt', DateTimeColumn::class, ['label' => 'Added', 'format' => 'd M Y, H:i:s', 'globalSearchable' => false])
            ->createAdapter(GroupedByORMAdapter::class, [
                'entity' => Series::class,
                'query' => [
                    function (QueryBuilder $builder) {
                        $builder
                            ->select('series', 'aliasSet', 'primary', 'alias',
                                '(select count(work) from App\\Entity\\Book\\Work work where identity(work.partOfSeries) = series) as worksWritten'
                            )
                            ->from(Series::class, 'series')
                            ->andWhere('series.deletedAt IS NULL')
                            ->join('series.aliasSet', 'aliasSet')
                            ->join('aliasSet.primary', 'primary')
                            ->join('primary.alias', 'alias')
                            ->groupBy('series', 'aliasSet', 'primary', 'alias');
                    },
                    new SearchCriteriaProvider()
                ]
            ]);
    }
}
