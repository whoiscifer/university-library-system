<?php

declare(strict_types=1);

namespace App\Entity\Book;

use App\Entity\Book;
use App\Entity\Book\Alias\AliasSet;
use App\Entity\Book\Author\AuthorCreditSet;
use App\Entity\Book\Edition\Dimensions;
use App\Entity\Book\Edition\EditionAuthor;
use App\Entity\Book\Edition\EditionFormat;
use App\Entity\Book\Edition\EditionGroup;
use App\Entity\Book\Edition\EditionStatus;
use App\Entity\Book\Edition\EditionWork;
use App\Entity\FileSet;
use DateTimeImmutable;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Gedmo\SoftDeleteable\Traits\SoftDeleteableEntity;
use Gedmo\Timestampable\Traits\TimestampableEntity;

#[ORM\Entity]
class Edition
{
    use SoftDeleteableEntity;
    use TimestampableEntity;

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    public ?int $id;

    #[ORM\Column(nullable: true)]
    public ?string $disambiguation = null;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    public ?string $description = null;

    #[ORM\Column(nullable: true)]
    public ?DateTimeImmutable $releaseDate = null;

    #[ORM\ManyToOne(targetEntity: Publisher::class, inversedBy: 'editions')]
    #[ORM\JoinColumn(name: 'publisher_id', referencedColumnName: 'id', nullable: true)]
    public ?Publisher $publisher = null;

    #[ORM\Embedded(class: Dimensions::class)]
    public ?Dimensions $dimensions = null;

    #[ORM\Column(nullable: true)]
    public ?int $weight = null;  // in grams

    #[ORM\Column(nullable: true)]
    public ?int $pages = null;

    #[ORM\ManyToOne(targetEntity: EditionFormat::class, inversedBy: 'editions')]
    #[ORM\JoinColumn(name: 'format_id', referencedColumnName: 'id', nullable: true)]
    public ?EditionFormat $format = null;

    #[ORM\ManyToOne(targetEntity: EditionStatus::class, inversedBy: 'editions')]
    #[ORM\JoinColumn(name: 'status_id', referencedColumnName: 'id', nullable: true)]
    public ?EditionStatus $status = null;

    #[ORM\ManyToOne(targetEntity: Language::class, inversedBy: 'editions')]
    #[ORM\JoinColumn(name: 'language_id', referencedColumnName: 'id', nullable: true)]
    public ?Language $language = null;

    #[ORM\ManyToOne(targetEntity: EditionGroup::class, inversedBy: 'editions')]
    #[ORM\JoinColumn(name: 'group_id', referencedColumnName: 'id', nullable: false)]
    public EditionGroup $group;

    #[ORM\OneToOne(targetEntity: AliasSet::class, cascade: ['persist'], orphanRemoval: true)]
    #[ORM\JoinColumn(name: 'alias_set_id', referencedColumnName: 'id', nullable: false)]
    public AliasSet $aliasSet;

    #[ORM\OneToOne(targetEntity: IdentifierSet::class, cascade: ['persist'], orphanRemoval: true)]
    #[ORM\JoinColumn(name: 'identifier_set_id', referencedColumnName: 'id', nullable: true)]
    public ?IdentifierSet $identifierSet = null;

    #[ORM\OneToOne(targetEntity: AuthorCreditSet::class, cascade: ['persist'], orphanRemoval: true)]
    #[ORM\JoinColumn(name: 'author_credit_set_id', referencedColumnName: 'id', nullable: false)]
    public AuthorCreditSet $authorCreditSet;

    #[ORM\OneToOne(targetEntity: FileSet::class, cascade: ['persist'], orphanRemoval: true)]
    #[ORM\JoinColumn(name: 'image_set_id', referencedColumnName: 'id', nullable: true)]
    public ?FileSet $imageSet = null;

    /** @var Collection<int, EditionWork> */
    #[ORM\OneToMany(targetEntity: EditionWork::class, mappedBy: 'edition', cascade: ['persist'], orphanRemoval: true)]
    #[ORM\OrderBy(['sortOrder' => 'ASC'])]
    public Collection $works;

    /** @var Collection<int, EditionAuthor> */
    #[ORM\OneToMany(targetEntity: EditionAuthor::class, mappedBy: 'edition', cascade: ['persist'], orphanRemoval: true)]
    #[ORM\OrderBy(['sortOrder' => 'ASC'])]
    public Collection $authors;

    /** @var Collection<int, Book> */
    #[ORM\OneToMany(targetEntity: Book::class, mappedBy: 'edition', fetch: 'EXTRA_LAZY')]
    public Collection $books;

    public function __construct(?int $id = null)
    {
        $this->id = $id;
        $this->works = new ArrayCollection();
        $this->authors = new ArrayCollection();
        $this->books = new ArrayCollection();
    }
}
