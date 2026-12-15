<?php

declare(strict_types=1);

namespace App\Entity;

use Doctrine\Common\Collections\ArrayCollection;
use Gedmo\Timestampable\Traits\TimestampableEntity;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;
use DateTimeImmutable;
use DateTimeZone;

#[ORM\Entity]
class LibraryCard
{
    use TimestampableEntity;

    #[ORM\Id]
    #[ORM\OneToOne(targetEntity: User::class, inversedBy: 'libraryCard')]
    #[ORM\JoinColumn(name: 'user_id', referencedColumnName: 'id', nullable: false)]
    public User $user;

    #[ORM\Column]
    public string $cardHolderName;

    /** @var Collection<int, CardRenewal> */
    #[ORM\OneToMany(targetEntity: CardRenewal::class, mappedBy: 'libraryCard', cascade: ['persist'], orphanRemoval: true)]
    #[ORM\OrderBy(['createdAt' => 'ASC'])]
    public Collection $renewals;

    public function __construct()
    {
        $this->renewals = new ArrayCollection();
    }

    public function isValidAt(?DateTimeImmutable $asOf = null): bool
    {
        $kualaLumpur = new DateTimeZone('Asia/Kuala_Lumpur');
        $today = ($asOf ?? new DateTimeImmutable('now', new DateTimeZone('UTC')))
            ->setTimezone($kualaLumpur)
            ->format('Y-m-d');
        $latestExpiryDay = null;

        foreach ($this->renewals as $renewal) {
            $expiryDay = $renewal->expiresAt->setTimezone($kualaLumpur)->format('Y-m-d');
            if ($latestExpiryDay === null || $expiryDay > $latestExpiryDay) {
                $latestExpiryDay = $expiryDay;
            }
        }

        // The card is invalid on its displayed expiry date in Kuala Lumpur.
        return $latestExpiryDay !== null && $today < $latestExpiryDay;
    }
}
