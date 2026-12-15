<?php

declare(strict_types=1);

namespace App\Application\Login\Auth\Constraints;

use Attribute;
use Override;
use Symfony\Component\Validator\Constraints as Assert;

// https://cheatsheetseries.owasp.org/cheatsheets/Authentication_Cheat_Sheet.html#implement-proper-password-strength-controls
// - Minimum length 8 for MFA, and 15 for no MFA.
// - Maximum length at least 4096.
// - Allow usage of all characters.
// - No requirement for upper or lower case or numbers or special characters.
// - No periodic password changes.
#[Attribute(Attribute::TARGET_PROPERTY | Attribute::TARGET_METHOD | Attribute::IS_REPEATABLE)]
final class Password extends Assert\Compound
{
    private const int MIN_LENGTH = 15;

    /** Shown under the new password fields, so keep it in step with the rules below. */
    public const string HINT = 'Use at least '.self::MIN_LENGTH.' characters. Avoid common or easily guessed passwords.';

    #[Override]
    protected function getConstraints(array $options): array
    {
        return [
            new Assert\Length(
                min: self::MIN_LENGTH,
                max: 4096,
                // max length allowed by Symfony for security reasons
                minMessage: 'Your password should be at least {{ limit }} characters',
            ),
            new Assert\PasswordStrength(),
            new Assert\NotCompromisedPassword()
        ];
    }
}
