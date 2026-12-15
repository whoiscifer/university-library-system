<?php

declare(strict_types=1);

namespace App\Twig\Components\User;

use App\Application\User\Booking\AttendeeEmailLookup;
use App\Entity\User;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Component\Validator\Constraints\Email;
use Symfony\Component\Validator\Constraints\Length;
use Symfony\Component\Validator\Validator\ValidatorInterface;
use Symfony\UX\LiveComponent\Attribute\AsLiveComponent;
use Symfony\UX\LiveComponent\Attribute\LiveProp;
use Symfony\UX\LiveComponent\DefaultActionTrait;

#[AsLiveComponent]
#[IsGranted('IS_AUTHENTICATED_FULLY')]
final class GuestEmail
{
    use DefaultActionTrait;

    #[LiveProp]
    public string $inputId;

    #[LiveProp]
    public string $inputName;

    #[LiveProp(writable: true)]
    public string $email = '';

    public function __construct(
        private readonly AttendeeEmailLookup $lookup,
        private readonly Security $security,
        private readonly ValidatorInterface $validator,
    ) {
    }

    /** @return array{valid: ?bool, message: string}|null */
    public function getEmailStatus(): ?array
    {
        $email = trim($this->email);
        if ($email === '') {
            return null;
        }
        if (count($this->validator->validate($email, [new Email(), new Length(max: 254)])) > 0) {
            return ['valid' => false, 'message' => 'Enter a valid email address.'];
        }

        $user = $this->security->getUser();
        if ($user instanceof User && strcasecmp($user->email, $email) === 0) {
            return ['valid' => false, 'message' => 'Enter your guest’s email address.'];
        }

        $registered = $this->lookup->allRegistered([$email]);
        if ($registered === null) {
            return ['valid' => null, 'message' => 'Email verification is temporarily unavailable.'];
        }

        return $registered
            ? ['valid' => true, 'message' => 'Registered user']
            : ['valid' => false, 'message' => 'No registered user found'];
    }
}
