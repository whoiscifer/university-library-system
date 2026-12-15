<?php

declare(strict_types=1);

namespace App\Application\Login\Auth\EmailAuth;

use Override;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\EmailType;
use Symfony\Component\Form\Extension\Core\Type\PasswordType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Security\Core\Validator\Constraints\UserPassword;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * @template-extends AbstractType<array{email: string, currentPassword: string}>
 */
final class AccountEmailType extends AbstractType
{
    #[Override]
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('email', EmailType::class, [
                'label' => 'New email address',
                'attr' => ['autocomplete' => 'off'],
                'constraints' => [
                    new Assert\NotBlank(),
                    // The mailer refuses some addresses the default check allows, such as "a..b@example.com".
                    new Assert\Sequentially([new Assert\Email(), new Assert\Email(mode: Assert\Email::VALIDATION_MODE_STRICT)]),
                    new Assert\Length(max: 254),
                ],
            ])
            ->add('currentPassword', PasswordType::class, [
                // Browsers fill in the saved sign-in for "current-password", and ignore "off" on passwords.
                'attr' => ['autocomplete' => 'new-password'],
                'constraints' => [new Assert\NotBlank(), new UserPassword()],
            ]);
    }

    #[Override]
    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['csrf_token_id' => 'account_email_change']);
    }
}
