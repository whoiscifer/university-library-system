<?php

declare(strict_types=1);

namespace App\Application\Login\Auth\PasswordReset;

use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Attribute\AsFormType;
use Symfony\Component\Form\Attribute\FormField;
use Symfony\Component\Form\Extension\Core\Type\EmailType;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * @template-extends AbstractType<ResetPasswordRequestDto>
 */
#[AsFormType]
final class ResetPasswordRequestDto extends AbstractType
{
    #[FormField(EmailType::class, [
        'attr' => ['autocomplete' => 'email'],
        'empty_data' => '',
    ])]
    #[Assert\NotBlank(message: 'Please enter your email')]
    // The mailer refuses some addresses the default check allows, such as "a..b@example.com".
    #[Assert\Sequentially([new Assert\Email(), new Assert\Email(mode: Assert\Email::VALIDATION_MODE_STRICT)])]
    #[Assert\Length(max: 254)]
    public string $email = '';
}
