<?php

declare(strict_types=1);

namespace App\Application\Admin\Publisher;

use App\Entity\Book\Language;
use App\Entity\Book\Publisher;
use App\Entity\Book\Publisher\PublisherType;
use Override;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CollectionType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints as Assert;

/** @extends AbstractType<Publisher> */
final class PublisherEditDto extends AbstractType
{
    #[Override]
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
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
            ->add('disambiguation', TextType::class, ['required' => false, 'constraints' => [new Assert\Length(max: 255)]])
            ->add('aliases', CollectionType::class, [
                'label' => 'Alternative names', 'property_path' => 'aliasSet.alternativeNames',
                'entry_type' => TextType::class, 'entry_options' => ['label' => 'Alternative name', 'constraints' => [new Assert\NotBlank(), new Assert\Length(max: 255)]],
                'required' => false, 'allow_add' => true, 'allow_delete' => true,
            ])
            ->add('type', EntityType::class, [
                'label' => 'Publisher type', 'class' => PublisherType::class, 'choice_label' => 'label', 'required' => false,
            ]);
    }

    #[Override]
    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => Publisher::class,
            'csrf_token_id' => 'catalogue_publisher',
        ]);
    }
}
