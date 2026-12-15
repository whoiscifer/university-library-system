<?php

declare(strict_types=1);

namespace App\Application\Admin\Publisher;

use App\Entity\Book\Publisher;
use App\Infrastructure\GroupedByORMAdapter;
use Doctrine\ORM\QueryBuilder;
use Omines\DataTablesBundle\Adapter\Doctrine\ORM\SearchCriteriaProvider;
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
final readonly class PublisherTableType implements DataTableTypeInterface
{
    public function __construct(
        private UrlGeneratorInterface $urlGenerator,
    )
    {
    }

    public function GenerateLink(int $value): string
    {
        $href = $this->urlGenerator->generate('app_admin_publisher', ['id' => $value]);

        return "<a class='stretched-link theme-inverse underline-opacity-20 hover:underline-opacity-100' href='$href'>#$value</a>";
    }

    #[Override]
    public function configure(DataTable $dataTable, array $options): void
    {
        $dataTable
            ->add('id', TextColumn::class, ['propertyPath' => '[0].id', 'label' => 'ID', 'render' => [$this, 'GenerateLink']])
            ->add('type', TextColumn::class, ['propertyPath' => '[0].type.label', 'label' => 'Type', 'field' => 'type.label', 'globalSearchable' => false])
            ->add('image', TextColumn::class, ['label' => 'Image', 'globalSearchable' => false, 'render' => function ($_, $context) {
                if ($context[0]->imageSet == null)
                    return '';

                foreach ($context[0]->imageSet->files as $file) {
                    $href = $this->urlGenerator->generate('app_image', [
                        'id' => $file->id,
                        'dimensions' => '100',
                    ]);
                    return "<img src='$href' alt='{$context[0]->aliasSet->getPrimaryAlias()->name}'>";
                }
                return '';
            }])
            ->add('name', TextColumn::class, ['propertyPath' => '[0].aliasSet.primary.alias.name', 'label' => 'Publisher', 'field' => 'alias.name', 'render' => function (string $value, array $context) {
                if ($context[0]->disambiguation) {
                    return $value . ' (' . $context[0]->disambiguation . ')';
                }
                return $value;
            }])
            ->add('editionsPublished', NumberColumn::class, ['propertyPath' => '[editionsPublished]', 'label' => 'Published Count', 'field' => 'editionsPublished', 'globalSearchable' => false])
            ->add('updatedAt', DateTimeColumn::class, ['label' => 'Updated', 'format' => 'd M Y, H:i:s', 'globalSearchable' => false])
            ->add('createdAt', DateTimeColumn::class, ['label' => 'Added', 'format' => 'd M Y, H:i:s', 'globalSearchable' => false])
            ->createAdapter(GroupedByORMAdapter::class, [
                'entity' => Publisher::class,
                'query' => [
                    function (QueryBuilder $builder) {
                        $builder
                            ->select('publisher', 'type', 'aliasSet', 'primary', 'alias',
                                '(select count(edition) from App\\Entity\\Book\\Edition edition where identity(edition.publisher) = publisher) as editionsPublished'
                            )
                            ->from(Publisher::class, 'publisher')
                            ->andWhere('publisher.deletedAt IS NULL')
                            ->leftJoin('publisher.type', 'type')
                            ->join('publisher.aliasSet', 'aliasSet')
                            ->join('aliasSet.primary', 'primary')
                            ->join('primary.alias', 'alias')
                            ->leftJoin('publisher.imageSet', 'imageSet')
                            ->leftJoin('imageSet.files', 'files');
                    },
                    new SearchCriteriaProvider()
                ]
            ]);
    }
}
