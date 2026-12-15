<?php

declare(strict_types=1);

namespace App\Twig\Components\User;

use App\Entity\Book\Edition;
use Symfony\UX\TwigComponent\Attribute\AsTwigComponent;

#[AsTwigComponent]
final class CatalogueCard
{
    /** @var array{id: int, title: string, format: ?string, pages: ?int, authors: string, availableCopies: int} */
    public array $edition;
    /** @var array{q: ?string, category: ?int} */
    public array $filters;
    public int $page;
    public ?string $coverUrl = null;
    public bool $isSaved = false;
    public bool $isCatalogue = false;
}
