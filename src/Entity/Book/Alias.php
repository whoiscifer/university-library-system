<?php

declare(strict_types=1);

namespace App\Entity\Book;

use App\Entity\Book\Alias\AliasSet;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
class Alias
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    public ?int $id;

    #[ORM\Column]
    public string $name;

    #[ORM\ManyToOne(targetEntity: Language::class, inversedBy: 'aliases')]
    #[ORM\JoinColumn(name: 'language_id', referencedColumnName: 'id', nullable: true)]
    public ?Language $language = null;

    #[ORM\ManyToOne(targetEntity: AliasSet::class, inversedBy: 'aliases')]
    #[ORM\JoinColumn(name: 'set_id', referencedColumnName: 'id', nullable: false, onDelete: 'CASCADE')]
    public AliasSet $set;

    public function __construct(?int $id = null)
    {
        $this->id = $id;
    }
}
