<?php

declare(strict_types=1);

namespace App\Entity;

use App\Entity\Book\BookCondition;
use App\Entity\Book\Edition;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;
use Gedmo\SoftDeleteable\Traits\SoftDeleteableEntity;
use Gedmo\Timestampable\Traits\TimestampableEntity;

#[ORM\Entity]
class Book
{
    use SoftDeleteableEntity;
    use TimestampableEntity;

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    public ?int $id;

    #[ORM\Column(nullable: true)]
    public ?string $comment;

    #[ORM\Column(nullable: true)]
    public ?string $shelfLocation;

    #[ORM\ManyToOne(targetEntity: Edition::class, inversedBy: 'books')]
    #[ORM\JoinColumn(name: 'edition_id', referencedColumnName: 'id', nullable: false)]
    public Edition $edition;

    #[ORM\ManyToOne(targetEntity: BookCondition::class, inversedBy: 'books')]
    #[ORM\JoinColumn(name: 'condition_id', referencedColumnName: 'id', nullable: false)]
    public BookCondition $condition;

    #[ORM\OneToOne(targetEntity: FileSet::class, cascade: ['persist'], orphanRemoval: true)]
    #[ORM\JoinColumn(name: 'image_set_id', referencedColumnName: 'id', nullable: true)]
    public ?FileSet $imageSet = null;

    /** @var Collection<int, Borrow> */
    #[ORM\OneToMany(targetEntity: Borrow::class, mappedBy: 'book', fetch: 'EXTRA_LAZY')]
    public Collection $borrows;

    /** @var Collection<int, CartItem> */
    #[ORM\OneToMany(targetEntity: CartItem::class, mappedBy: 'book')]
    public Collection $cartItems;

    /** @var Collection<int, WishlistItem> */
    #[ORM\OneToMany(targetEntity: WishlistItem::class, mappedBy: 'book')]
    public Collection $wishlistItems;

    public function __construct(?int $id = null)
    {
        $this->id = $id;
        $this->borrows = new ArrayCollection();
        $this->cartItems = new ArrayCollection();
        $this->wishlistItems = new ArrayCollection();
    }

    public function getCurrentBorrow(): ?Borrow
    {
        return $this->borrows->findFirst(static fn ($_, Borrow $borrow): bool => $borrow->isActive());
    }

    public function addImage(File $image): void
    {
        $this->imageSet ??= new FileSet();
        $image->set = $this->imageSet;
        $this->imageSet->files->add($image);
    }

    public function isAvailable(): bool
    {
        return $this->getCurrentBorrow() === null;
    }
}
