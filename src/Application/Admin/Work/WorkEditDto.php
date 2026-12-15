<?php

declare(strict_types=1);

namespace App\Application\Admin\Work;

use App\Entity\Book\Language;
use App\Entity\Book\Series;
use App\Entity\Book\Work;
use App\Entity\Book\Work\WorkType;
use Doctrine\ORM\EntityRepository;
use Doctrine\ORM\QueryBuilder;
use Override;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Validator\Constraints as Assert;

/** @extends AbstractType<Work> */
final class WorkEditDto extends AbstractType
{
    public function __construct(private readonly UrlGeneratorInterface $urls)
    {
    }

    #[Override]
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $languageOptions = [
            'class' => Language::class,
            'choice_label' => 'label',
            'choice_lazy' => true,
            'required' => false,
            'placeholder' => 'Select a language',
            'attr' => [
                'data-book-picker' => '',
                'data-book-lookup' => $this->urls->generate('app_admin_language_select2_choices'),
                'data-placeholder' => 'Search languages',
            ],
        ];

        $builder
            ->add('name', TextType::class, [
                'property_path' => 'aliasSet.primaryAlias.name',
                'empty_data' => '',
                'constraints' => [new Assert\NotBlank(), new Assert\Length(max: 255)],
                'attr' => ['maxlength' => 255, 'autofocus' => true],
            ])
            ->add('disambiguation', TextType::class, [
                'required' => false,
                'constraints' => [new Assert\Length(max: 255)],
                'attr' => ['maxlength' => 255],
            ])
            ->add('type', EntityType::class, [
                'class' => WorkType::class,
                'label' => 'Work type',
                'choice_label' => 'label',
                'required' => false,
                'placeholder' => 'Select a work type',
                'query_builder' => static fn (EntityRepository $repository): QueryBuilder => $repository
                    ->createQueryBuilder('type')
                    ->orderBy('type.label', 'ASC'),
            ])
            ->add('language', EntityType::class, $languageOptions + [
                'label' => 'Work language',
            ])
            ->add('partOfSeries', EntityType::class, [
                'class' => Series::class,
                'label' => 'Series',
                'choice_label' => 'aliasSet.primaryAlias.name',
                'choice_lazy' => true,
                'required' => false,
                'placeholder' => 'Select a series',
                'query_builder' => static fn (EntityRepository $repository): QueryBuilder => $repository
                    ->createQueryBuilder('series')
                    ->where('series.deletedAt IS NULL'),
                'attr' => [
                    'data-book-picker' => '',
                    'data-book-lookup' => $this->urls->generate('app_admin_series_select2_choices'),
                    'data-placeholder' => 'Search series',
                ],
            ]);
    }

    #[Override]
    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => Work::class,
            'csrf_token_id' => 'catalogue_work',
        ]);
    }
}
