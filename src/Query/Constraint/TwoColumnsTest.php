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

namespace League\Csv\Query\Constraint;

use League\Csv\Query\QueryException;
use League\Csv\Query\QueryTestCase;
use PHPUnit\Framework\Attributes\Test;

final class TwoColumnsTest extends QueryTestCase
{
    #[Test]
    public function it_can_filter_the_tabular_data_based_on_the_column_value(): void
    {
        $predicate = TwoColumns::filterOn('Country', '=', 'City');
        $result = $this->stmt->where($predicate)->process($this->document);

        self::assertCount(0, $result);
    }

    #[Test]
    public function it_can_filter_the_tabular_data_based_on_the_column_value_and_the_column_offset(): void
    {
        $predicate = TwoColumns::filterOn(0, 'contains', 0);
        $result = $this->stmt->where($predicate)->process($this->document);

        self::assertCount(5, $result);
    }

    #[Test]
    public function it_can_filter_the_tabular_data_using_a_list_mixing_column_offsets_and_column_names(): void
    {
        $predicate = TwoColumns::filterOn('City', 'IN', [4, 'Country']);
        $result = $this->stmt->where($predicate)->process($this->document);

        self::assertCount(5, $result);
    }

    #[Test]
    public function it_reads_both_bounds_from_the_current_record(): void
    {
        $predicate = TwoColumns::filterOn('stock', 'BETWEEN', ['min', 'max']);

        self::assertTrue($predicate(['stock' => 10, 'min' => 5, 'max' => 10], 0));
        self::assertFalse($predicate(['stock' => 10, 'min' => 12, 'max' => 20], 1));
    }

    #[Test]
    public function it_passes_object_properties_to_the_callback_in_column_order(): void
    {
        $predicate = TwoColumns::filterOn('requested', fn (int $a, int $b): bool => $a > $b, 'shipped');

        self::assertTrue($predicate((object) ['requested' => 5, 'shipped' => 3], 0));
    }

    #[Test]
    public function it_rejects_an_invalid_reference_before_reading_a_missing_column(): void
    {
        $predicate = TwoColumns::filterOn('missing', 'BETWEEN', ['min']);
        $this->expectException(QueryException::class);
        $this->expectExceptionMessageMatches('/Between/');

        $predicate(['min' => 5], 0);
    }

    #[Test]
    public function it_will_throw_if_the_column_does_not_exist(): void
    {
        $predicate = TwoColumns::filterOn('City', '=', 'Capital');
        $this->expectExceptionObject(QueryException::dueToUnknownColumn('City', []));

        $predicate(['Capital' => 'Dakar'], 0);
    }
}
