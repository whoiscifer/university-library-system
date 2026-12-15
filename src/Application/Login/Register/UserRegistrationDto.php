<?php

declare(strict_types=1);

namespace App\Application\Login\Register;

use App\Application\Login\Auth\Constraints as AuthAssert;
use App\Application\User\Account\EditAccount\AccountDetailsDto;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Attribute\AsFormType;
use Symfony\Component\Form\Attribute\FormField;
use Symfony\Component\Form\Extension\Core\Type\EmailType;
use Symfony\Component\Form\Extension\Core\Type\PasswordType;
use Symfony\Component\Form\Extension\Core\Type\RepeatedType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * @template-extends AbstractType<UserRegistrationDto>
 */
#[AsFormType]
final class UserRegistrationDto extends AbstractType
{
    #[FormField(TextType::class, [
        'attr' => ['autocomplete' => 'username'],
        'empty_data' => '',
        'required' => true,
        'trim' => true,
    ])]
    #[Assert\NotBlank]
    #[Assert\Length(max: 255)]
    public string $username = '';

    // https://cheatsheetseries.owasp.org/cheatsheets/Email_Validation_and_Verification_Cheat_Sheet.html
    #[FormField(EmailType::class, [
        'attr' => ['autocomplete' => 'email'],
        'empty_data' => '',
        'required' => true,
        'trim' => true,
    ])]
    #[Assert\NotBlank(message: 'Please enter an email')]
    // The mailer refuses some addresses the default check allows, such as "a..b@example.com".
    #[Assert\Sequentially([new Assert\Email(), new Assert\Email(mode: Assert\Email::VALIDATION_MODE_STRICT)])]
    #[Assert\Length(max: 254)]
    public string $email = '';

    #[FormField(RepeatedType::class, [
        'type' => PasswordType::class,
        'options' => [
            'attr' => ['autocomplete' => 'new-password'],
        ],
        'first_options' => [
            'label' => 'Password',
            'help' => AuthAssert\Password::HINT,
        ],
        'second_options' => [
            'label' => 'Repeat Password',
        ],
        'invalid_message' => 'The password fields must match.',
        'required' => true,
        'mapped' => true,
    ])]
    #[Assert\NotBlank(message: 'Please enter a password')]
    #[AuthAssert\Password]
    public string $plainPassword = '' {
        // An empty repeated field is submitted as null.
        set(?string $value) => $value ?? '';
    }
}
