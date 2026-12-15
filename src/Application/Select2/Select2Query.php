<?php

declare(strict_types=1);

namespace App\Application\Select2;

use Symfony\Component\Validator\Constraints as Assert;

final readonly class Select2Query
{
    public function __construct(
        #[Assert\Length(max: 255, normalizer: 'trim')]
        public string $q = '',
        #[Assert\Range(min: 1, max: 1_000_000)]
        public int $page = 1,
    ) {
    }
}
