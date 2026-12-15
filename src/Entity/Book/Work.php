<?php

declare(strict_types=1);

namespace App\Entity\Book;

use App\Entity\Book\Alias\AliasSet;
use App\Entity\Book\Edition\EditionWork;
use App\Entity\Book\Work\WorkAuthor;
use App\Entity\Book\Work\WorkType;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;
use Gedmo\SoftDeleteable\Traits\SoftDeleteableEntity;
use Gedmo\Timestampable\Traits\TimestampableEntity;

#[ORM\Entity]
class Work
{
    use SoftDeleteableEntity;
    use TimestampableEntity;

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    public ?int $id;

    #[ORM\Column(nullable: true)]
    public ?string $disambiguation = null;

    #[ORM\ManyToOne(targetEntity: WorkType::class, inversedBy: 'works')]
    #[ORM\JoinColumn(name: 'type_id', referencedColumnName: 'id', nullable: true)]
    public ?WorkType $type = null;

    #[ORM\ManyToOne(targetEntity: Language::class, inversedBy: 'works')]
    #[ORM\JoinColumn(name: 'language_id', referencedColumnName: 'id', nullable: true)]
    public ?Language $language = null;

    #[ORM\ManyToOne(targetEntity: Series::class, inversedBy: 'works')]
    #[ORM\JoinColumn(name: 'part_of_series_id', referencedColumnName: 'id', nullable: true)]
    public ?Series $partOfSeries = null;

    #[ORM\OneToOne(targetEntity: AliasSet::class, cascade: ['persist'], orphanRemoval: true)]
    #[ORM\JoinColumn(name: 'alias_set_id', referencedColumnName: 'id', nullable: false)]
    public AliasSet $aliasSet;

    #[ORM\OneToOne(targetEntity: IdentifierSet::class, cascade: ['persist'], orphanRemoval: true)]
    #[ORM\JoinColumn(name: 'identifier_set_id', referencedColumnName: 'id', nullable: true)]
    public ?IdentifierSet $identifierSet;

    /** @var Collection<int, WorkAuthor> */
    #[ORM\OneToMany(targetEntity: WorkAuthor::class, mappedBy: 'work', cascade: ['persist'], orphanRemoval: true)]
    public Collection $authors;

    /** @var Collection<int, Edition> */
    #[ORM\OneToMany(targetEntity: EditionWork::class, mappedBy: 'work')]
    public Collection $editions;

    public function __construct(?int $id = null)
    {
        $this->id = $id;
        $this->authors = new ArrayCollection();
        $this->editions = new ArrayCollection();
    }
}
