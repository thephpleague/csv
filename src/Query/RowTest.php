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

namespace League\Csv\Query;

use PHPUnit\Framework\TestCase;

final class RowTest extends TestCase
{
    public function testNamedFieldsAndOffsetsCanReferToDifferentValues(): void
    {
        $row = Row::from(['first' => null, 0 => 'second', 'last' => 'third']);

        self::assertNull($row->value('first'));
        self::assertNull($row->value(0));
        self::assertSame('second', $row->value('0'));
        self::assertSame('third', $row->value(-1));
        self::assertSame([0 => null, 1 => 'second', 'last' => 'third', -3 => null], $row->select(0, 1, 'last', -3, 1));
    }

    public function testUnknownOffsetReportsTheOriginalIndex(): void
    {
        $record = ['name' => 'Jane'];
        $this->expectExceptionObject(QueryException::dueToUnknownColumn(-2, $record));

        Row::from($record)->value(-2);
    }

    public function testMissingFieldIsDifferentFromANullValue(): void
    {
        $record = ['name' => null];
        $this->expectExceptionObject(QueryException::dueToUnknownColumn('email', $record));

        Row::from($record)->value('email');
    }

    public function testObjectLookupStillResolvesPublicProperties(): void
    {
        $row = Row::from((object) ['name' => 'Jane']);

        self::assertSame('Jane', $row->value('name'));
        self::assertSame(['name' => 'Jane'], $row->select('name'));
    }
}
