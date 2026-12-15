<?php

declare(strict_types=1);

namespace App\Application\User\Account\EditAccount;

use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Attribute\AsFormType;
use Symfony\Component\Form\Attribute\FormField;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * @template-extends AbstractType<AccountDetailsDto>
 */
#[AsFormType]
class AccountDetailsDto extends AbstractType
{
    #[FormField(TextType::class, ['trim' => true, 'empty_data' => '', 'attr' => ['autocomplete' => 'username']])]
    #[Assert\NotBlank]
    #[Assert\Length(max: 255)]
    public string $username = '';
}
