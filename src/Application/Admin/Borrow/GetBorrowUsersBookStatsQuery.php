<?php

declare(strict_types=1);

namespace App\Application\Admin\Borrow;

use DateTimeImmutable;
use Symfony\Component\Validator\Constraints as Assert;

final readonly class GetBorrowUsersBookStatsQuery
{
    public const string RECENT_BORROW_COUNT = 'recent_borrow_count';
    public const string ALL_TIME_BORROW_COUNT = 'all_time_borrow_count';
    public const string PERCENTAGE_BORROWER = 'percentage_borrower';
    public const string RECENT_FAVOURITE_BOOK_COUNT = 'recent_favourite_book_count';
    public const string ALL_TIME_FAVOURITE_BOOK_COUNT = 'all_time_favourite_book_count';

    public const string ASC = 'asc';
    public const string DESC = 'desc';

    /**
     * @param DateTimeImmutable|null $startRange
     * @param DateTimeImmutable|null $endRange
     * @param list<int>|null $userIds
     * @param list<string>|null $orderBys
     * @param int|null $limit
     */
    public function __construct(
        public ?DateTimeImmutable $startRange,
        public ?DateTimeImmutable $endRange,
        #[Assert\All(
            new Assert\GreaterThan(0)
        )]
        public ?array             $userIds,
        #[Assert\All(
            new Assert\Callback(
                static function (string $value) {
                    return GetBorrowUsersBookStatsQuery::GetOrderColumn($value) != null;
                }
            )
        )]
        public ?array             $orderBys,
        #[Assert\GreaterThan(0)]
        public ?int               $limit
    )
    {
    }

    public function GetUserIdClause(string $column, string $param = ':userIds'): ?string
    {
        return $this->userIds != null  ? $column . ' in (' . $param . ')' : null;
    }

    public function GetTimeRangeClause(string $column, string $param1 = ':startRange', string $param2 = ':endRange'): ?string
    {
        if ($this->startRange && $this->endRange) {
            return $column . ' between ' . $param1 . ' and ' . $param2;
        } else if ($this->startRange) {
            return $column . ' > ' . $param1;
        } else if ($this->endRange) {
            return $column . ' < ' . $param2;
        } else {
            return null;
        }
    }

    public function GetOrderByClauses(): ?string
    {
        if ($this->orderBys == null) {
            return null;
        }

        $orders = array_map(self::GetOrderColumn(...), $this->orderBys);
        $orders = array_map(fn ($a) => $a['column'] . ' ' . $a['direction'], $orders);
        return join(', ', $orders);
    }

    /**
     * @param string $orderBy
     * @return ?array{column: string, direction: string}
     */
    public static function GetOrderColumn(string $orderBy): ?array
    {
        $orderBy = explode('-', $orderBy);
        if (count($orderBy) != 2) {
            return null;
        }

        $column = match ($orderBy[0]) {
            self::RECENT_BORROW_COUNT => 'recent_borrow_count',
            self::ALL_TIME_BORROW_COUNT => 'all_time_borrow_count',
            self::PERCENTAGE_BORROWER => 'percentage_borrower',
            self::RECENT_FAVOURITE_BOOK_COUNT => 'json_value(recent_favourite_book, \'$.count\')',
            self::ALL_TIME_FAVOURITE_BOOK_COUNT => 'json_value(all_time_favourite_book, \'$.count\')',
            default => null
        };
        if ($column == null) {
            return null;
        }

        $direction = match ($orderBy[1]) {
            self::ASC => 'ASC',
            self::DESC => 'DESC',
            default => null
        };
        if ($direction == null) {
            return null;
        }

        return [
            'column' => $column,
            'direction' => $direction
        ];
    }
}
