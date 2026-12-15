<?php

declare(strict_types=1);

namespace App\Application\User\Account\EditAccount;

use App\Application\Login\Auth\ChangePasswordDto;
use Symfony\Component\Form\Attribute\AsFormType;
use Symfony\Component\Form\Attribute\FormField;
use Symfony\Component\Form\Extension\Core\Type\PasswordType;
use Symfony\Component\Security\Core\Validator\Constraints\UserPassword;
use Symfony\Component\Validator\Constraints\NotBlank;

#[AsFormType]
final class AccountPasswordDto extends ChangePasswordDto
{
    #[FormField(PasswordType::class, ['empty_data' => '', 'attr' => ['autocomplete' => 'current-password']])]
    #[NotBlank]
    #[UserPassword]
    public string $currentPassword = '';
}
