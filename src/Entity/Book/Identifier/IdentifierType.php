<?php

declare(strict_types=1);

namespace App\Entity\Book\Identifier;

use App\Entity\Book\Identifier;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Gedmo\Mapping\Annotation as Gedmo;

#[Gedmo\Tree(type: 'nested')]
#[ORM\Entity]
#[ORM\InheritanceType('SINGLE_TABLE')]
#[ORM\DiscriminatorColumn(name: 'entity_type', type: 'string')]
#[ORM\DiscriminatorMap([
    'edition' => EditionIdentifierType::class,
    'author' => AuthorIdentifierType::class
])]
abstract class IdentifierType
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    public ?int $id;

    #[ORM\Column(unique: true)]
    public string $label;

    #[ORM\Column(length: 1024)]
    public string $description;

    #[ORM\Column(nullable: true)]
    public ?string $detectionRegex;

    #[ORM\Column(nullable: true)]
    public ?string $validationRegex;

    #[ORM\Column]
    public string $partialLink;

    #[Gedmo\TreeLeft]
    #[ORM\Column(name: 'lft', type: Types::INTEGER)]
    public int $lft;

    #[Gedmo\TreeRight]
    #[ORM\Column(name: 'rgt', type: Types::INTEGER)]
    public int $rgt;

    #[Gedmo\TreeParent]
    #[ORM\ManyToOne(targetEntity: IdentifierType::class, inversedBy: 'children')]
    #[ORM\JoinColumn(name: 'parent_id', referencedColumnName: 'id', nullable: true, onDelete: 'CASCADE')]
    public ?IdentifierType $parent;

    /** @var Collection<int, IdentifierType> */
    #[ORM\OneToMany(targetEntity: IdentifierType::class, mappedBy: 'parent', cascade: ['persist', 'remove'])]
    #[ORM\OrderBy(['lft' => 'ASC'])]
    public Collection $children;

    /** @var Collection<int, Identifier> */
    #[ORM\OneToMany(targetEntity: Identifier::class, mappedBy: 'type', fetch: 'EXTRA_LAZY')]
    public Collection $identifiers;

    public function __construct(?int $id = null)
    {
        $this->id = $id;
        $this->children = new ArrayCollection();
        $this->identifiers = new ArrayCollection();
    }

    public function validate(string $value): bool
    {
        if (null === $this->validationRegex || '' === $this->validationRegex) {
            return true;
        }

        return 1 === @preg_match('~'.str_replace('~', '\\~', $this->validationRegex).'~D', $value);
    }
}
