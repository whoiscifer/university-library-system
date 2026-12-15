<?php

declare(strict_types=1);

namespace App\Application\Login\Auth;

use App\Application\Login\Auth\Constraints as AuthAssert;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Attribute\AsFormType;
use Symfony\Component\Form\Attribute\FormField;
use Symfony\Component\Form\Extension\Core\Type\PasswordType;
use Symfony\Component\Form\Extension\Core\Type\RepeatedType;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * @template-extends AbstractType<ChangePasswordDto>
 */
#[AsFormType]
class ChangePasswordDto extends AbstractType
{
    #[FormField(RepeatedType::class, [
        'type' => PasswordType::class,
        'options' => [
            'attr' => ['autocomplete' => 'new-password'],
        ],
        'first_options' => [
            'label' => 'New password',
            'help' => AuthAssert\Password::HINT,
        ],
        'second_options' => [
            'label' => 'Repeat Password',
        ],
        'invalid_message' => 'The password fields must match.',
        'required' => true,
    ])]
    #[Assert\NotBlank(message: 'Please enter a password')]
    #[AuthAssert\Password]
    public string $plainPassword = '' {
        // An empty repeated field is submitted as null.
        set(?string $value) => $value ?? '';
    }
}
