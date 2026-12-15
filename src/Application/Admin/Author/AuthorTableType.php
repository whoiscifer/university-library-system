<?php

declare(strict_types=1);

namespace App\Application\Admin\Author;

use App\Entity\Book\Author;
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
final readonly class AuthorTableType implements DataTableTypeInterface
{
    public function __construct(
        private UrlGeneratorInterface $urlGenerator,
    )
    {
    }

    public function GenerateLink(int $value): string
    {
        $href = $this->urlGenerator->generate('app_admin_author', ['id' => $value]);

        return "<a class='stretched-link theme-inverse underline-opacity-20 hover:underline-opacity-100' href='$href'>#$value</a>";
    }

    #[Override]
    public function configure(DataTable $dataTable, array $options): void
    {
        $dataTable
            ->add('id', TextColumn::class, ['label' => 'ID', 'render' => [$this, 'GenerateLink']])
            ->add('name', TextColumn::class, ['label' => 'Author', 'field' => 'alias.name', 'render' => function (string $value, Author $context) {
                if ($context->disambiguation) {
                    return $value . ' (' . $context->disambiguation . ')';
                }
                return $value;
            }])
            ->add('image', TextColumn::class, ['label' => 'Image', 'globalSearchable' => false, 'render' => function ($_, Author $context) {
                if ($context->imageSet == null)
                    return '';

                foreach ($context->imageSet->files as $file) {
                    $href = $this->urlGenerator->generate('app_image', [
                        'id' => $file->id,
                        'dimensions' => '100',
                    ]);
                    return "<img src='$href' alt='{$context->aliasSet->getPrimaryAlias()->name}'>";
                }
                return '';
            }])
            ->add('type', TextColumn::class, ['label' => 'Type', 'field' => 'type.label', 'globalSearchable' => false])
            ->add('gender', TextColumn::class, ['label' => 'Gender', 'field' => 'gender.label', 'globalSearchable' => false])
            ->add('updatedAt', DateTimeColumn::class, ['label' => 'Updated', 'format' => 'd M Y, H:i:s', 'globalSearchable' => false])
            ->add('createdAt', DateTimeColumn::class, ['label' => 'Added', 'format' => 'd M Y, H:i:s', 'globalSearchable' => false])
            ->createAdapter(FetchJoinORMAdapter::class, [
                'entity' => Author::class,
                'query' => [
                    function (QueryBuilder $builder) {
                        $builder
                            ->select('author', 'type', 'gender', 'aliasSet', 'primary', 'alias')
                            ->from(Author::class, 'author')
                            ->andWhere('author.deletedAt IS NULL')
                            ->leftJoin('author.type', 'type')
                            ->leftJoin('author.gender', 'gender')
                            ->join('author.aliasSet', 'aliasSet')
                            ->join('aliasSet.primary', 'primary')
                            ->join('primary.alias', 'alias')
                            ->leftJoin('author.imageSet', 'imageSet')
                            ->leftJoin('imageSet.files', 'files');
                    },
                    new SearchCriteriaProvider()
                ]
            ]);
    }
}
