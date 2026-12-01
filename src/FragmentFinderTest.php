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

namespace League\Csv;

use PHPUnit\Framework\TestCase;

final class FragmentFinderTest extends TestCase
{
    public function test_returning_the_first_found_match(): void
    {
        $reader = Reader::fromString("a,b\nc,d\n");
        $finder = new FragmentFinder();
        $found = $finder->findFirst('cell=3,1-2,2;1,1', $reader);
        self::assertInstanceOf(TabularDataReader::class, $found);

        self::assertSame(['a'], $found->first());
    }

    public function test_cell_selection_uses_the_same_rows_as_row_selection_with_a_header(): void
    {
        $reader = Reader::fromString("date,temperature,place\n2011-01-01,1,Galway\n2011-01-02,-1,Galway\n2011-01-03,0,Galway\n2011-01-01,6,Berkeley\n")
            ->setHeaderOffset(0);
        $finder = new FragmentFinder();

        self::assertSame(
            [3 => ['date' => '2011-01-03', 'temperature' => '0', 'place' => 'Galway']],
            iterator_to_array($finder->findFirstOrFail('row=4', $reader)->getRecords())
        );
        self::assertSame(
            [3 => ['date' => '2011-01-03']],
            iterator_to_array($finder->findFirstOrFail('cell=4,1', $reader)->getRecords())
        );
        self::assertSame(
            [2 => ['temperature' => '-1'], 3 => ['temperature' => '0']],
            iterator_to_array($finder->findFirstOrFail('cell=3,2-4,2', $reader)->getRecords())
        );
        self::assertSame(
            [3 => ['place' => 'Galway'], 4 => ['place' => 'Berkeley']],
            iterator_to_array($finder->findFirstOrFail('cell=4,3-*', $reader)->getRecords())
        );
    }
}
