<?php

declare(strict_types=1);

namespace App\Application\Admin\Series;

use App\Entity\Book\Language;
use App\Entity\Book\Series;
use App\Entity\Book\Work;
use Doctrine\ORM\EntityRepository;
use Doctrine\ORM\QueryBuilder;
use Override;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CollectionType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints as Assert;

/** @extends AbstractType<Series> */
final class SeriesEditDto extends AbstractType
{
    #[Override]
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $seriesId = ($options['data'] ?? null)?->id;
        $builder->add('name', TextType::class, [
            'property_path' => 'aliasSet.primaryAlias.name',
            'empty_data' => '',
            'constraints' => [new Assert\NotBlank(), new Assert\Length(max: 255)],
            'attr' => ['maxlength' => 255, 'autofocus' => true],
        ])
            ->add('nameLanguage', EntityType::class, [
                'label' => 'Name language', 'property_path' => 'aliasSet.primaryAlias.language',
                'class' => Language::class, 'choice_label' => 'label', 'required' => false, 'choice_lazy' => true,
                'attr' => ['data-catalogue-lookup' => 'language'],
            ])
            ->add('aliases', CollectionType::class, [
                'label' => 'Alternative names', 'property_path' => 'aliasSet.alternativeNames',
                'entry_type' => TextType::class, 'entry_options' => ['label' => 'Alternative name', 'constraints' => [new Assert\NotBlank(), new Assert\Length(max: 255)]],
                'required' => false, 'allow_add' => true, 'allow_delete' => true,
            ])
            ->add('works', EntityType::class, [
                'class' => Work::class, 'choice_label' => 'aliasSet.primaryAlias.name',
                'multiple' => true, 'choice_lazy' => true, 'required' => false, 'by_reference' => false,
                'attr' => ['data-catalogue-lookup' => 'work'],
                'help' => 'Works already assigned to a different series cannot be added.',
                'query_builder' => static fn (EntityRepository $repository): QueryBuilder => $repository
                    ->createQueryBuilder('work')->where('work.deletedAt IS NULL')
                    ->andWhere('work.partOfSeries IS NULL OR work.partOfSeries = :series')->setParameter('series', $seriesId),
                'getter' => static fn (Series $series): array => $series->works->filter(static fn (Work $work): bool => !$work->isDeleted())->getValues(),
                'setter' => static function (Series $series, iterable $selected): void {
                    $works = is_array($selected) ? $selected : iterator_to_array($selected, false);
                    foreach ($series->works as $work) {
                        if (!$work->isDeleted() && !in_array($work, $works, true)) {
                            $work->partOfSeries = null;
                            $series->works->removeElement($work);
                        }
                    }
                    foreach ($works as $work) {
                        if (!$series->works->contains($work)) {
                            $series->works->add($work);
                        }
                        $work->partOfSeries = $series;
                    }
                },
            ]);
    }

    #[Override]
    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => Series::class,
            'csrf_token_id' => 'catalogue_series',
        ]);
    }
}
