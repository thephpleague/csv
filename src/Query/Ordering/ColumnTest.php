<?php

/**
 * League.Csv (https://csv.thephpleague.com)
 *
 * (c) Ignace Nyamagana Butera <nyamsprod@gmail.com>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

declare(strict_types=1);

namespace League\Csv\Query\Ordering;

use League\Csv\Query\QueryTestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use SortDirection;

final class ColumnTest extends QueryTestCase
{
    #[Test]
    #[DataProvider('provideDirections')]
    public function it_normalizes_the_direction(SortDirection|string|int $direction, string $expected): void
    {
        self::assertSame($expected, Column::sortOn('Country', $direction)->direction);
    }

    public static function provideDirections(): iterable
    {
        yield 'ascending enum' => [SortDirection::Ascending, 'ASC'];
        yield 'descending enum' => [SortDirection::Descending, 'DESC'];
        yield 'SORT_ASC' => [SORT_ASC, 'ASC'];
        yield 'SORT_DESC' => [SORT_DESC, 'DESC'];
        yield 'Asc' => [' Asc ', 'ASC'];
        yield 'ascending' => ['ascending', 'ASC'];
        yield 'up' => ['up', 'ASC'];
        yield 'Desc' => [' Desc ', 'DESC'];
        yield 'descending' => ['descending', 'DESC'];
        yield 'down' => ['down', 'DESC'];
    }

    #[Test]
    public function it_can_order_the_tabular_date_in_descending_order(): void
    {
        $stmt = $this->stmt->orderBy(
            Column::sortOn('Country', SortDirection::Descending)
        );

        self::assertSame('UK', $stmt->process($this->document)->first()['Country']);
    }

    #[Test]
    public function it_can_order_the_tabular_date_in_ascending_order(): void
    {
        $stmt = $this->stmt->orderBy(
            Column::sortOn('Country', SortDirection::Ascending)
        );

        self::assertSame('UK', $stmt->process($this->document)->nth(4)['Country']);
    }

    #[Test]
    public function it_can_order_using_a_specific_order_algo(): void
    {
        $stmt = $this->stmt->orderBy(
            Column::sortOn(
                'Country',
                SortDirection::Descending,
                fn (string $a, string $b): int => strlen($a) <=> strlen($b)  /* @phpstan-ignore-line */
            )
        );

        self::assertSame('Germany', $stmt->process($this->document)->first()['Country']);
    }

    #[Test]
    public function it_distinguishes_null_from_a_missing_column(): void
    {
        $sort = Column::sortOn('price', 'ASC');
        self::assertSame(-1, $sort(['price' => null], ['price' => 10]));

        $this->expectException(\League\Csv\Query\QueryException::class);
        $sort(['price' => null], []);
    }

    #[Test]
    public function it_compares_mixed_records_and_positional_columns(): void
    {
        $sort = Column::sortOn('price', 'DESC');
        self::assertSame(1, $sort(['price' => 5], (object) ['price' => 10]));

        $last = Column::sortOn(-1, 'ASC');
        self::assertSame(-1, $last([2 => 5], [3 => 10]));
    }
}
