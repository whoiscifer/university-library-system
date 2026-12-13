<?php

declare(strict_types=1);

namespace App\Application\User;

use App\Entity\Book\Edition;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\RequestStack;

final readonly class CartItems
{
    private const string SESSION_KEY = 'library_cart';

    public function __construct(private RequestStack $requests, private EntityManagerInterface $em)
    {
    }

    /** @return list<int> */
    public function editionIds(): array
    {
        return array_keys($this->items());
    }

    public function contains(int $editionId): bool
    {
        return isset($this->items()[$editionId]);
    }

    public function clear(): void
    {
        $this->requests->getSession()->remove(self::SESSION_KEY);
    }

    public function update(int $editionId, bool $add): bool
    {
        $items = $this->items();
        if ($add) {
            if ($this->em->getRepository(Edition::class)->count(['id' => $editionId, 'deletedAt' => null]) === 0) {
                return false;
            }

            $items[$editionId] = true;
        } else {
            unset($items[$editionId]);
        }

        $this->requests->getSession()->set(self::SESSION_KEY, $items);

        return true;
    }

    /** @return array<int, true> */
    private function items(): array
    {
        return $this->requests->getSession()->get(self::SESSION_KEY, []);
    }
}
