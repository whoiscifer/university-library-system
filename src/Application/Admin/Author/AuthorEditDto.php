<?php

declare(strict_types=1);

namespace App\Application\Admin\Author;

use App\Entity\Book\Author;
use App\Entity\Book\Author\AuthorType;
use App\Entity\Book\Author\Gender;
use App\Entity\Book\Identifier;
use App\Entity\Book\IdentifierSet;
use App\Entity\Book\Language;
use Doctrine\ORM\EntityManagerInterface;
use Override;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CollectionType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Form\FormError;
use Symfony\Component\Form\FormEvents;
use Symfony\Component\Form\Event\PostSubmitEvent;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints as Assert;

/** @extends AbstractType<Author> */
final class AuthorEditDto extends AbstractType
{
    public function __construct(private readonly EntityManagerInterface $em)
    {
    }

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
            ->add('identifiers', CollectionType::class, [
                'entry_type' => AuthorIdentifierEntryType::class,
                'required' => false, 'allow_add' => true, 'allow_delete' => true, 'error_bubbling' => false,
                'getter' => static fn (Author $author): array => ($author->identifierSet?->identifiers
                    ->map(static fn (Identifier $identifier): array => ['type' => $identifier->type, 'value' => $identifier->value])->getValues()) ?? [],
                'setter' => static function (Author $_1, array $_2): void {},
            ])
            ->add('type', EntityType::class, [
                'label' => 'Author type', 'class' => AuthorType::class, 'choice_label' => 'label', 'required' => false,
            ])
            ->add('gender', EntityType::class, [
                'class' => Gender::class, 'choice_label' => 'label', 'required' => false,
            ])
            ->add('description', TextareaType::class, ['required' => false, 'attr' => ['rows' => 5]]);

        $builder->addEventListener(FormEvents::POST_SUBMIT, $this->applyIdentifiers(...), -1024);
    }

    private function applyIdentifiers(PostSubmitEvent $event): void
    {
        $form = $event->getForm();
        $author = $form->getData();
        if (!$author instanceof Author || !$form->isValid()) {
            return;
        }

        $repository = $this->em->getRepository(Identifier::class);
        $seen = $identifiers = [];
        foreach ($form->get('identifiers') as $row) {
            $type = $row->get('type')->getData();
            $field = $row->get('value');
            $value = $field->getData();
            if (!$type->validate($value)) {
                $field->addError(new FormError('Enter a valid '.$type->label.'.'));
                continue;
            }
            $existing = $repository->findOneBy(['type' => $type, 'value' => $value]);
            $key = null !== $existing ? 'id:'.$existing->id : $type->id.':'.mb_strtolower($value);
            if (isset($seen[$key]) || (null !== $existing && $existing->set !== $author->identifierSet)) {
                $field->addError(new FormError('This identifier is already in use.'));
                continue;
            }
            $seen[$key] = true;
            $identifiers[] = [$existing, $type, $value];
        }

        if (0 !== count($form->get('identifiers')->getErrors(true)) || ([] === $identifiers && null === $author->identifierSet)) {
            return;
        }
        $set = $author->identifierSet ??= new IdentifierSet();
        $unused = $set->identifiers->toArray();
        foreach ($identifiers as [$existing, $type, $value]) {
            if (null !== $existing) {
                unset($unused[$set->identifiers->indexOf($existing)]);
                $existing->value = $value;
                continue;
            }
            $identifier = new Identifier();
            $identifier->type = $type;
            $identifier->value = $value;
            $identifier->set = $set;
            $set->identifiers->add($identifier);
        }
        foreach ($unused as $identifier) {
            $set->identifiers->removeElement($identifier);
        }
    }

    #[Override]
    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => Author::class,
            'csrf_token_id' => 'catalogue_author',
        ]);
    }
}
