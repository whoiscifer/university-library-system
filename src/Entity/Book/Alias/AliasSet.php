<?php

declare(strict_types=1);

namespace App\Entity\Book\Alias;

use App\Entity\Book\Alias;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
class AliasSet
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    public ?int $id;

    #[ORM\OneToOne(targetEntity: AliasSetPrimary::class, mappedBy: 'set', cascade: ['persist'], orphanRemoval: true)]
    public AliasSetPrimary $primary;

    /** @var Collection<int, Alias> */
    #[ORM\OneToMany(targetEntity: Alias::class, mappedBy: 'set', cascade: ['persist'], orphanRemoval: true)]
    public Collection $aliases;

    public function __construct(?int $id = null)
    {
        $this->id = $id;
        $this->aliases = new ArrayCollection();
    }

    public static function withPrimaryName(string $name): self
    {
        $set = new self();
        $alias = new Alias();
        $alias->name = $name;
        $alias->set = $set;
        $set->aliases->add($alias);
        $set->primary = new AliasSetPrimary();
        $set->primary->set = $set;
        $set->primary->alias = $alias;

        return $set;
    }

    public function getPrimaryAlias(): Alias
    {
        return $this->primary->alias;
    }

    /** @return array<int, string> */
    public function getAlternativeNames(): array
    {
        $primary = $this->getPrimaryAlias();

        return $this->aliases->filter(static fn (Alias $alias): bool => $alias !== $primary)
            ->map(static fn (Alias $alias): string => $alias->name)->toArray();
    }

    /** @param array<int, string|null> $names */
    public function setAlternativeNames(array $names): void
    {
        $primary = $this->getPrimaryAlias();
        $existing = $this->aliases->toArray();
        foreach ($existing as $key => $alias) {
            if ($alias !== $primary && !isset($names[$key])) {
                $this->aliases->remove($key);
            }
        }
        foreach ($names as $key => $name) {
            if (null === $name) {
                continue;
            }
            $alias = $existing[$key] ?? null;
            if (null === $alias || $alias === $primary) {
                $alias = new Alias();
                $alias->set = $this;
                $this->aliases->add($alias);
            }
            $alias->name = $name;
        }
    }
}
