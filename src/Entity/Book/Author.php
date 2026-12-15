<?php

declare(strict_types=1);

namespace App\Entity\Book;

use App\Entity\Book\Alias\AliasSet;
use App\Entity\Book\Author\AuthorCredit;
use App\Entity\Book\Author\AuthorType;
use App\Entity\Book\Author\Gender;
use App\Entity\Book\Edition\EditionAuthor;
use App\Entity\Book\Work\WorkAuthor;
use App\Entity\FileSet;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Gedmo\SoftDeleteable\Traits\SoftDeleteableEntity;
use Gedmo\Timestampable\Traits\TimestampableEntity;

#[ORM\Entity]
class Author
{
    use SoftDeleteableEntity;
    use TimestampableEntity;

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    public ?int $id;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    public ?string $description = null;

    #[ORM\Column(nullable: true)]
    public ?string $disambiguation = null;

    #[ORM\ManyToOne(targetEntity: AuthorType::class, inversedBy: 'authors')]
    #[ORM\JoinColumn(name: 'type_id', referencedColumnName: 'id', nullable: true)]
    public ?AuthorType $type = null;

    #[ORM\ManyToOne(targetEntity: Gender::class, inversedBy: 'authors')]
    #[ORM\JoinColumn(name: 'gender', referencedColumnName: 'id', nullable: true)]
    public ?Gender $gender = null;

    #[ORM\OneToOne(targetEntity: AliasSet::class, cascade: ['persist'], orphanRemoval: true)]
    #[ORM\JoinColumn(name: 'alias_set_id', referencedColumnName: 'id', nullable: false)]
    public AliasSet $aliasSet;

    #[ORM\OneToOne(targetEntity: IdentifierSet::class, cascade: ['persist'], orphanRemoval: true)]
    #[ORM\JoinColumn(name: 'identifier_set_id', referencedColumnName: 'id', nullable: true)]
    public ?IdentifierSet $identifierSet = null;

    #[ORM\OneToOne(targetEntity: FileSet::class, cascade: ['persist'], orphanRemoval: true)]
    #[ORM\JoinColumn(name: 'image_set_id', referencedColumnName: 'id', nullable: true)]
    public ?FileSet $imageSet;

    /** @var Collection<int, AuthorCredit> */
    #[ORM\OneToMany(targetEntity: AuthorCredit::class, mappedBy: 'author', fetch: 'EXTRA_LAZY')]
    public Collection $editionCredits;

    /** @var Collection<int, EditionAuthor> */
    #[ORM\OneToMany(targetEntity: EditionAuthor::class, mappedBy: 'author', fetch: 'EXTRA_LAZY')]
    public Collection $editions;

    /** @var Collection<int, WorkAuthor> */
    #[ORM\OneToMany(targetEntity: WorkAuthor::class, mappedBy: 'author', fetch: 'EXTRA_LAZY')]
    public Collection $works;

    public function __construct(?int $id = null)
    {
        $this->id = $id;
        $this->editionCredits = new ArrayCollection();
        $this->editions = new ArrayCollection();
        $this->works = new ArrayCollection();
    }
}
