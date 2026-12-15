<?php

declare(strict_types=1);

namespace App\Entity;

use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;
use Gedmo\SoftDeleteable\Traits\SoftDeleteableEntity;
use Gedmo\Timestampable\Traits\TimestampableEntity;
use Override;
use Scheb\TwoFactorBundle\Model\Email\TwoFactorInterface as TwoFactorTotpInterface;
use Scheb\TwoFactorBundle\Model\Totp\TotpConfiguration;
use Scheb\TwoFactorBundle\Model\Totp\TotpConfigurationInterface;
use Scheb\TwoFactorBundle\Model\Totp\TwoFactorInterface as TwoFactorEmailInterface;
use Symfony\Component\Clock\Clock;
use Symfony\Component\Security\Core\User\PasswordAuthenticatedUserInterface;
use Symfony\Component\Security\Core\User\UserInterface;

#[ORM\Entity]
class User implements UserInterface, PasswordAuthenticatedUserInterface, TwoFactorEmailInterface, TwoFactorTotpInterface
{
    use SoftDeleteableEntity;
    use TimestampableEntity;

    public const string ROLE_STUDENT = 'ROLE_STUDENT';
    public const string ROLE_LECTURER = 'ROLE_LECTURER';
    public const string ROLE_STAFF = 'ROLE_STAFF';
    public const string ROLE_ADMIN = 'ROLE_ADMIN';

    private const int EMAIL_CODE_LIFETIME = 300;
    public const int EMAIL_CODE_RESEND_DELAY = 30;

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    public ?int $id;

    #[ORM\Column(unique: true)]
    public string $username;

    #[ORM\Column(length: 254, unique: true)]
    public string $email;

    #[ORM\Column]
    public bool $emailVerified = false;

    #[ORM\Column(options: ['default' => false])]
    public bool $emailTwoFactorEnabled = false;

    #[ORM\Column(length: 255)]
    public string $password;

    /** @var array<string> */
    #[ORM\Column]
    public array $roles = [];

    #[ORM\Column(nullable: true)]
    public ?string $totpSecret = null;

    #[ORM\Column(nullable: true)]
    public ?string $authCode = null;

    #[ORM\OneToOne(targetEntity: LibraryCard::class, mappedBy: 'user', cascade: ['persist'], orphanRemoval: true)]
    public ?LibraryCard $libraryCard = null;

    #[ORM\OneToOne(targetEntity: Cart::class, mappedBy: 'member', cascade: ['persist'], orphanRemoval: true)]
    public ?Cart $cart = null;

    #[ORM\OneToOne(targetEntity: Wishlist::class, mappedBy: 'member', cascade: ['persist'], orphanRemoval: true)]
    public ?Wishlist $wishlist = null;

    /** @var Collection<int, Enquiry> */
    #[ORM\OneToMany(targetEntity: Enquiry::class, mappedBy: 'user', cascade: ['persist'], fetch: 'EXTRA_LAZY', orphanRemoval: true)]
    public Collection $enquiries;

    /** @var Collection<int, Booking> */
    #[ORM\OneToMany(targetEntity: Booking::class, mappedBy: 'user', cascade: ['persist'], fetch: 'EXTRA_LAZY', orphanRemoval: true)]
    public Collection $bookings;

    /** @var Collection<int, Borrow> */
    #[ORM\OneToMany(targetEntity: Borrow::class, mappedBy: 'user', cascade: ['persist'], fetch: 'EXTRA_LAZY', orphanRemoval: true)]
    public Collection $borrows;

    public function __construct(?int $id = null)
    {
        $this->id = $id;
        $this->enquiries = new ArrayCollection();
        $this->bookings = new ArrayCollection();
        $this->borrows = new ArrayCollection();
    }

    #[Override]
    public function getPassword(): ?string
    {
        return $this->password;
    }

    #[Override]
    public function getRoles(): array
    {
        $roles = $this->roles;
        $roles[] = 'ROLE_USER';

        return array_unique($roles);
    }

    #[Override]
    public function getUserIdentifier(): string
    {
        return $this->email;
    }

    #[Override]
    public function isEmailAuthEnabled(): bool
    {
        return $this->emailVerified && $this->emailTwoFactorEnabled;
    }

    #[Override]
    public function isTotpAuthenticationEnabled(): bool
    {
        return (bool)$this->totpSecret;
    }

    #[Override]
    public function getEmailAuthRecipient(): string
    {
        return $this->email;
    }

    #[Override]
    public function getEmailAuthCode(): ?string
    {
        if ($this->authCode === null
            || preg_match('/\A([0-9]{6}):([1-9][0-9]{0,11}):[a-f0-9]{32}\z/', $this->authCode, $record) !== 1
            || (int) $record[2] <= Clock::get()->now()->getTimestamp()
        ) {
            return null;
        }

        return $record[1];
    }

    #[Override]
    public function setEmailAuthCode(string $authCode): void
    {
        $expiresAt = Clock::get()->now()->getTimestamp() + self::EMAIL_CODE_LIFETIME;
        $this->authCode = sprintf('%s:%d:%s', $authCode, $expiresAt, bin2hex(random_bytes(16)));
    }

    /** Seconds left before another sign-in code may be emailed. */
    public function getEmailAuthResendDelay(): int
    {
        if ($this->authCode === null || $this->getEmailAuthCode() === null) {
            return 0;
        }

        $issuedAt = (int) explode(':', $this->authCode)[1] - self::EMAIL_CODE_LIFETIME;

        return max(0, $issuedAt + self::EMAIL_CODE_RESEND_DELAY - Clock::get()->now()->getTimestamp());
    }

    #[Override]
    public function getTotpAuthenticationUsername(): ?string
    {
        return $this->username;
    }

    #[Override]
    public function getTotpAuthenticationConfiguration(): ?TotpConfigurationInterface
    {
        $period = 30;
        $digits = 6;
        return $this->isTotpAuthenticationEnabled()
            ? new TotpConfiguration($this->totpSecret, TotpConfiguration::ALGORITHM_SHA1, $period, $digits)
            : null;
    }
}
