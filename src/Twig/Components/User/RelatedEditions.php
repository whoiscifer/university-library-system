<?php

declare(strict_types=1);

namespace App\Twig\Components\User;

use App\Application\User\Catalogue;
use App\Application\User\CatalogueCovers;
use App\Application\User\SavedBooks;
use App\Entity\Book\Edition;
use App\Entity\Book\Edition\EditionGroup;
use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\UX\TwigComponent\Attribute\AsTwigComponent;

#[AsTwigComponent]
final class RelatedEditions
{
    public int $editionId;
    /** @var array{q: ?string, category: ?int} */
    public array $filters;

    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly CatalogueCovers        $coverProvider,
        private readonly Catalogue              $catalogue,
        private readonly SavedBooks             $savedBooks,
        #[CurrentUser] private readonly ?User    $user,
    )
    {
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function getEditions(): array
    {
        $editions = $this->entityManager->createQueryBuilder()
            ->from(Edition::class, 'start')
            ->join('start.group', 'editionGroup')
            ->join('editionGroup.editions', 'edition')
            ->join('edition.aliasSet', 'aliasSet')
            ->join('aliasSet.primary', 'primaryTitle')
            ->join('primaryTitle.alias', 'bookAlias')
            ->leftJoin('edition.format', 'editionFormat')
            ->where('start.id = :editionId')
            ->andWhere('edition.id != :editionId')
            ->select('edition.id AS id', 'bookAlias.name AS title', 'editionFormat.label AS format', 'edition.pages AS pages')
            ->setParameter('editionId', $this->editionId)
            ->getQuery()
            ->getArrayResult();

        $editions = $this->catalogue->withCatalogueMetadata($editions);

        $covers = $this->coverProvider->forEditions(array_map(fn($e) => $e['id'], $editions));
        foreach ($editions as $i => $edition) {
            $editions[$i]['coverUrl'] = $covers[$edition['id']] ?? null;
        }

        $saved = $this->savedBooks->editionIds($this->user);
        foreach ($editions as $i => $edition) {
            $editions[$i]['saved'] = in_array($edition['id'], $saved);
        }

        return $editions;
    }
}
