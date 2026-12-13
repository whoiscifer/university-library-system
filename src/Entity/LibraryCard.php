<?php

declare(strict_types=1);

namespace App\Entity;

use Doctrine\Common\Collections\ArrayCollection;
use Gedmo\Timestampable\Traits\TimestampableEntity;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;
use DateTimeImmutable;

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
        $asOf ??= new DateTimeImmutable();
        $latestExpiry = null;

        foreach ($this->renewals as $renewal) {
            if ($latestExpiry === null || $renewal->expiresAt > $latestExpiry) {
                $latestExpiry = $renewal->expiresAt;
            }
        }

        return $latestExpiry !== null && $latestExpiry > $asOf;
    }
}
