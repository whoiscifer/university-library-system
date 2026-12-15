<?php

declare(strict_types=1);

namespace App\Application\Admin\EditionGroup;

use App\Entity\Book\Edition\EditionGroup;
use Doctrine\ORM\QueryBuilder;
use Omines\DataTablesBundle\Adapter\Doctrine\FetchJoinORMAdapter;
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
final readonly class EditionGroupTableType implements DataTableTypeInterface
{
    public function __construct(
        private UrlGeneratorInterface $urlGenerator,
    )
    {
    }

    public function GenerateLink(int $value): string
    {
        $href = $this->urlGenerator->generate('app_admin_edition_group', ['id' => $value]);

        return "<a class='stretched-link theme-inverse underline-opacity-20 hover:underline-opacity-100' href='$href'>#$value</a>";
    }

    #[Override]
    public function configure(DataTable $dataTable, array $options): void
    {
        $dataTable
            ->add('id', TextColumn::class, ['label' => 'ID', 'render' => [$this, 'GenerateLink']])
            ->add('name', TextColumn::class, ['label' => 'Edition Group', 'field' => 'alias.name', 'render' => function (string $value, EditionGroup $context) {
                if ($context->disambiguation) {
                    return $value . ' (' . $context->disambiguation . ')';
                }
                return $value;
            }])
            ->add('type', TextColumn::class, ['label' => 'Type', 'field' => 'type.label', 'globalSearchable' => false])
            ->add('authors', TextColumn::class, ['label' => 'Authors', 'field' => 'credit.name', 'render' => function ($_, EditionGroup $context) {
                return $context->authorCreditSet->getCreditString();
            }])
            ->add('updatedAt', DateTimeColumn::class, ['label' => 'Updated', 'format' => 'd M Y, H:i:s', 'globalSearchable' => false])
            ->add('createdAt', DateTimeColumn::class, ['label' => 'Added', 'format' => 'd M Y, H:i:s', 'globalSearchable' => false])
            ->createAdapter(FetchJoinORMAdapter::class, [
                'entity' => EditionGroup::class,
                'query' => [
                    function (QueryBuilder $builder) {
                        $builder
                            ->select('editionGroup', 'type', 'aliasSet', 'primary', 'alias', 'authorCreditSet', 'credit')
                            ->from(EditionGroup::class, 'editionGroup')
                            ->andWhere('editionGroup.deletedAt IS NULL')
                            ->join('editionGroup.type', 'type')
                            ->join('editionGroup.aliasSet', 'aliasSet')
                            ->join('aliasSet.primary', 'primary')
                            ->join('primary.alias', 'alias')
                            ->join('editionGroup.authorCreditSet', 'authorCreditSet')
                            ->join('authorCreditSet.credits', 'credit');
                    },
                    new SearchCriteriaProvider()
                ]
            ]);
    }
}
