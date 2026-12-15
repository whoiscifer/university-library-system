<?php

declare(strict_types=1);

namespace App\Application\Admin\Work;

use App\Entity\Book\Work;
use Doctrine\ORM\QueryBuilder;
use Omines\DataTablesBundle\Adapter\Doctrine\ORM\SearchCriteriaProvider;
use Omines\DataTablesBundle\Adapter\Doctrine\ORMAdapter;
use Omines\DataTablesBundle\Column\DateTimeColumn;
use Omines\DataTablesBundle\Column\TextColumn;
use Omines\DataTablesBundle\DataTable;
use Omines\DataTablesBundle\DataTableTypeInterface;
use Override;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/**
 * @api
 */
final readonly class WorkTableType implements DataTableTypeInterface
{
    public function __construct(
        private UrlGeneratorInterface $urlGenerator,
    )
    {
    }

    public function GenerateLink(int $value): string
    {
        $href = $this->urlGenerator->generate('app_admin_work', ['id' => $value]);

        return "<a class='stretched-link theme-inverse underline-opacity-20 hover:underline-opacity-100' href='$href'>#$value</a>";
    }

    #[Override]
    public function configure(DataTable $dataTable, array $options): void
    {
        $dataTable
            ->add('id', TextColumn::class, ['label' => 'ID', 'render' => [$this, 'GenerateLink']])
            ->add('name', TextColumn::class, ['label' => 'Author', 'field' => 'alias.name', 'render' => function (string $value, Work $context) {
                if ($context->disambiguation) {
                    return $value . ' (' . $context->disambiguation . ')';
                }
                return $value;
            }])
            ->add('type', TextColumn::class, ['label' => 'Type', 'field' => 'type.label', 'globalSearchable' => false])
            ->add('language', TextColumn::class, ['label' => 'Language', 'field' => 'language.label', 'globalSearchable' => false])
            ->add('series', TextColumn::class, ['label' => 'Part of Series', 'field' => 'seriesAlias.name', 'globalSearchable' => false])
            ->add('updatedAt', DateTimeColumn::class, ['label' => 'Updated', 'format' => 'd M Y, H:i:s', 'globalSearchable' => false])
            ->add('createdAt', DateTimeColumn::class, ['label' => 'Added', 'format' => 'd M Y, H:i:s', 'globalSearchable' => false])
            ->createAdapter(ORMAdapter::class, [
                'entity' => Work::class,
                'query' => [
                    function (QueryBuilder $builder) {
                        $builder
                            ->select('work', 'type', 'language', 'aliasSet', 'primary', 'alias', 'series', 'seriesAliasSet', 'seriesPrimary', 'seriesAlias')
                            ->from(Work::class, 'work')
                            ->andWhere('work.deletedAt IS NULL')
                            ->leftJoin('work.type', 'type')
                            ->leftJoin('work.language', 'language')
                            ->join('work.aliasSet', 'aliasSet')
                            ->join('aliasSet.primary', 'primary')
                            ->join('primary.alias', 'alias')
                            ->leftJoin('work.partOfSeries', 'series')
                            ->leftjoin('series.aliasSet', 'seriesAliasSet')
                            ->leftjoin('seriesAliasSet.primary', 'seriesPrimary')
                            ->leftjoin('seriesPrimary.alias', 'seriesAlias');
                    },
                    new SearchCriteriaProvider()
                ]
            ]);
    }
}
