<?php

declare(strict_types=1);

namespace App\Application\Admin\Book;

use App\Entity\Book;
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
final readonly class BookTableType implements DataTableTypeInterface
{
    public function __construct(
        private UrlGeneratorInterface $urlGenerator,
    )
    {
    }

    public function GenerateLink(int $value): string
    {
        $href = $this->urlGenerator->generate('app_admin_book', ['id' => $value]);

        return "<a class='stretched-link facility-admin-id' href='$href'>#$value</a>";
    }

    private function renderCondition(string $label): string
    {
        $color = match (strtolower($label)) {
            'as new', 'fine', 'very good', 'good' => ' facility-admin-status-active',
            'fair' => ' book-condition-fair',
            'poor', 'unreadable' => ' book-condition-poor',
            default => '',
        };

        return '<span class="facility-admin-status'.$color.'">'.$label.'</span>';
    }

    #[Override]
    public function configure(DataTable $dataTable, array $options): void
    {
        $dataTable
            ->add('id', TextColumn::class, ['label' => 'ID', 'render' => [$this, 'GenerateLink']])
            ->add('book', TextColumn::class, ['label' => 'Book', 'field' => 'alias.name'])
            ->add('image', TextColumn::class, ['label' => 'Image', 'globalSearchable' => false, 'render' => function ($_, Book $context) {
                if ($context->imageSet == null)
                    return '';

                foreach ($context->imageSet->files as $file) {
                    $href = $this->urlGenerator->generate('app_image', [
                        'id' => $file->id,
                        'dimensions' => '100',
                    ]);
                    return "<img src='$href' alt='Book #$context->id";
                }
                return '';
            }])
            ->add('format', TextColumn::class, ['label' => 'Format', 'field' => 'format.label', 'globalSearchable' => false])
            ->add('condition', TextColumn::class, ['label' => 'Condition', 'field' => 'condition.label', 'globalSearchable' => false, 'render' => $this->renderCondition(...)])
            ->add('shelfLocation', TextColumn::class, ['label' => 'Location', 'globalSearchable' => false])
            ->add('comment', TextColumn::class, ['label' => 'Notes', 'globalSearchable' => false])
            ->add('updatedAt', DateTimeColumn::class, ['label' => 'Updated', 'format' => 'd M Y, H:i:s', 'globalSearchable' => false])
            ->add('createdAt', DateTimeColumn::class, ['label' => 'Added', 'format' => 'd M Y, H:i:s', 'globalSearchable' => false])
            ->createAdapter(FetchJoinORMAdapter::class, [
                'entity' => Book::class,
                'query' => [
                    function (QueryBuilder $builder) {
                        $builder
                            ->select('book', 'condition', 'edition', 'format', 'aliasSet', 'primary', 'alias')
                            ->from(Book::class, 'book')
                            ->join('book.condition', 'condition')
                            ->join('book.edition', 'edition')
                            ->leftJoin('edition.format', 'format')
                            ->join('edition.aliasSet', 'aliasSet')
                            ->join('aliasSet.primary', 'primary')
                            ->join('primary.alias', 'alias')
                            ->leftJoin('book.imageSet', 'imageSet')
                            ->leftJoin('imageSet.files', 'files')
                            ->where('book.deletedAt IS NULL');
                    },
                ],
                'criteria' => [new SearchCriteriaProvider()],
            ]);
    }
}
