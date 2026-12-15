<?php

declare(strict_types=1);

namespace App\Entity\Book\Edition;

use App\Entity\Book\Alias\AliasSet;
use App\Entity\Book\Author\AuthorCreditSet;
use App\Entity\Book\Edition;
use App\Entity\Book\IdentifierSet;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;
use Gedmo\SoftDeleteable\Traits\SoftDeleteableEntity;
use Gedmo\Timestampable\Traits\TimestampableEntity;

#[ORM\Entity]
class EditionGroup
{
    use SoftDeleteableEntity;
    use TimestampableEntity;

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    public ?int $id;

    #[ORM\Column(nullable: true)]
    public ?string $disambiguation = null;

    #[ORM\ManyToOne(targetEntity: EditionGroupType::class, inversedBy: 'editionGroups')]
    #[ORM\JoinColumn(name: 'type_id', referencedColumnName: 'id', nullable: true)]
    public ?EditionGroupType $type = null;

    #[ORM\OneToOne(targetEntity: AliasSet::class, cascade: ['persist'], orphanRemoval: true)]
    #[ORM\JoinColumn(name: 'alias_set_id', referencedColumnName: 'id', nullable: false)]
    public AliasSet $aliasSet;

    #[ORM\OneToOne(targetEntity: IdentifierSet::class, cascade: ['persist'], orphanRemoval: true)]
    #[ORM\JoinColumn(name: 'identifier_set_id', referencedColumnName: 'id', nullable: true)]
    public ?IdentifierSet $identifierSet = null;

    #[ORM\OneToOne(targetEntity: AuthorCreditSet::class, cascade: ['persist'], orphanRemoval: true)]
    #[ORM\JoinColumn(name: 'author_credit_set_id', referencedColumnName: 'id', nullable: false)]
    public AuthorCreditSet $authorCreditSet;

    /** @var Collection<int, Edition> */
    #[ORM\OneToMany(targetEntity: Edition::class, mappedBy: 'group', cascade: ['persist', 'remove'])]
    public Collection $editions;

    public function __construct(?int $id = null)
    {
        $this->id = $id;
        $this->editions = new ArrayCollection();
    }
}
