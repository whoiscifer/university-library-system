<?php

declare(strict_types=1);

namespace App\Application\Select2;

final readonly class Select2Choice
{
    public const int PAGE_SIZE = 15;

    /**
     * @param list<array{id: string, text: string, subtitle?: string}> $results
     * @param array{more: bool}                                       $pagination
     */
    public function __construct(
        public array $results = [],
        public array $pagination = ['more' => false],
    ) {
    }

    /** @param list<array{id: int|string, text: string, subtitle?: string}> $rows */
    public static function fromPage(array $rows): self
    {
        $results = array_map(
            static function (array $row): array {
                $result = ['id' => (string) $row['id'], 'text' => $row['text']];
                if ('' !== ($row['subtitle'] ?? '')) {
                    $result['subtitle'] = $row['subtitle'];
                }

                return $result;
            },
            array_slice($rows, 0, self::PAGE_SIZE),
        );

        return new self($results, ['more' => count($rows) > self::PAGE_SIZE]);
    }
}
