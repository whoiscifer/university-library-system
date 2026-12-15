<?php

declare(strict_types=1);

namespace App\Application\Admin\Book;

use App\Entity\Book;
use App\Entity\Book\BookCondition;
use App\Entity\Book\Edition;
use Doctrine\ORM\EntityRepository;
use Doctrine\ORM\QueryBuilder;
use Override;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\FileType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints as Assert;

/** @extends AbstractType<Book> */
final class BookEditDto extends AbstractType
{
    #[Override]
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('editionId', EntityType::class, [
                'class' => Edition::class,
                'property_path' => 'edition',
                'label' => 'Edition',
                'choice_label' => 'aliasSet.primaryAlias.name',
                'choice_lazy' => true,
                'placeholder' => 'Select an edition',
                'query_builder' => static fn (EntityRepository $repository): QueryBuilder => $repository
                    ->createQueryBuilder('edition')
                    ->where('edition.deletedAt IS NULL'),
                'setter' => static function (Book $book, ?Edition $edition): void {
                    if (null !== $edition) {
                        $book->edition = $edition;
                    }
                },
                'invalid_message' => 'Choose an existing edition from the catalogue.',
                'constraints' => [new Assert\NotNull()],
            ])
            ->add('condition', EntityType::class, [
                'class' => BookCondition::class,
                'choice_label' => 'label',
                'placeholder' => 'Select a condition',
                'setter' => static function (Book $book, ?BookCondition $condition): void {
                    if (null !== $condition) {
                        $book->condition = $condition;
                    }
                },
                'constraints' => [new Assert\NotNull()],
            ])
            ->add('shelfLocation', TextType::class, [
                'required' => false,
                'attr' => ['maxlength' => 255],
                'constraints' => [new Assert\Length(max: 255)],
            ])
            ->add('comment', TextareaType::class, [
                'label' => 'Copy notes',
                'required' => false,
                'attr' => ['rows' => 3, 'maxlength' => 255],
                'constraints' => [new Assert\Length(max: 255)],
            ])
            ->add('images', FileType::class, [
                'label' => 'Copy images',
                'mapped' => false,
                'required' => false,
                'multiple' => true,
                'attr' => ['accept' => 'image/png,image/jpeg,image/webp,image/avif'],
                'help' => 'Choose multiple PNG, JPEG, WebP or AVIF images (up to 8 MB each). Existing images are kept.',
                'constraints' => [new Assert\All([new Assert\Image(
                    maxSize: '8M',
                    mimeTypes: ['image/png', 'image/jpeg', 'image/webp', 'image/avif'],
                    maxWidth: 8000,
                    maxHeight: 8000,
                )])],
            ]);
    }

    #[Override]
    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefault('data_class', Book::class);
    }
}
