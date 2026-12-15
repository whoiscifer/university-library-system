<?php

declare(strict_types=1);

namespace App\Application\Admin\Author;

use App\Entity\Book\Identifier\AuthorIdentifierType;
use Override;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Validator\Constraints as Assert;

/** @extends AbstractType<array{type: ?AuthorIdentifierType, value: ?string}> */
final class AuthorIdentifierEntryType extends AbstractType
{
    #[Override]
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('type', EntityType::class, [
                'class' => AuthorIdentifierType::class, 'choice_label' => 'label',
                'placeholder' => 'Select an identifier type', 'constraints' => [new Assert\NotNull()],
            ])
            ->add('value', TextType::class, [
                'label' => 'Identifier', 'constraints' => [new Assert\NotBlank(), new Assert\Length(max: 255)],
            ]);
    }
}
