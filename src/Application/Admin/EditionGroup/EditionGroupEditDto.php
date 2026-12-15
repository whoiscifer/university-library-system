<?php

declare(strict_types=1);

namespace App\Application\Admin\EditionGroup;

use App\Entity\Book\Author;
use App\Entity\Book\Author\AuthorCredit;
use App\Entity\Book\Author\AuthorCreditSet;
use App\Entity\Book\Edition\EditionGroup;
use App\Entity\Book\Edition\EditionGroupType;
use App\Entity\Book\Language;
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

/** @extends AbstractType<EditionGroup> */
final class EditionGroupEditDto extends AbstractType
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
                'label' => 'Group type', 'class' => EditionGroupType::class, 'choice_label' => 'label', 'required' => false,
            ])
            ->add('authors', EntityType::class, [
                'label' => 'Author credits', 'class' => Author::class, 'choice_label' => 'aliasSet.primaryAlias.name',
                'multiple' => true, 'required' => false, 'choice_lazy' => true, 'by_reference' => false,
                'attr' => ['data-catalogue-lookup' => 'author'],
                'query_builder' => static fn (EntityRepository $repository): QueryBuilder => $repository
                    ->createQueryBuilder('author')->where('author.deletedAt IS NULL'),
                'getter' => static fn (EditionGroup $group): array => isset($group->authorCreditSet)
                    ? $group->authorCreditSet->credits->map(static fn (AuthorCredit $credit): Author => $credit->author)->getValues()
                    : [],
                'setter' => static function (EditionGroup $group, iterable $authors): void {
                    if (!isset($group->authorCreditSet)) {
                        $group->authorCreditSet = new AuthorCreditSet();
                        $group->authorCreditSet->beginPhrase = '';
                    }
                    $set = $group->authorCreditSet;
                    $selected = is_array($authors) ? array_values($authors) : iterator_to_array($authors, false);
                    if ($set->credits->map(static fn (AuthorCredit $credit): Author => $credit->author)->getValues() === $selected) {
                        return;
                    }
                    $existing = [];
                    foreach ($set->credits as $credit) {
                        $existing[$credit->position] = $credit;
                    }
                    foreach ($selected as $position => $author) {
                        $credit = $existing[$position] ?? new AuthorCredit();
                        if (!isset($existing[$position])) {
                            $credit->set = $set;
                            $credit->position = $position;
                            $set->credits->add($credit);
                        }
                        if (!isset($credit->author) || $credit->author !== $author) {
                            $credit->author = $author;
                            $credit->name = $author->aliasSet->getPrimaryAlias()->name;
                        }
                        $credit->joinPhrase = $position < count($selected) - 1 ? ', ' : '';
                        unset($existing[$position]);
                    }
                    foreach ($existing as $credit) {
                        $set->credits->removeElement($credit);
                    }
                },
            ]);
    }

    #[Override]
    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => EditionGroup::class,
            'csrf_token_id' => 'catalogue_edition_group',
        ]);
    }
}
