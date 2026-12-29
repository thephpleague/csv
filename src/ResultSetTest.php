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

use ArrayIterator;
use Iterator;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;

use function current;
use function in_array;
use function iterator_to_array;
use function json_encode;
use function next;
use function tmpfile;

#[Group('reader')]
final class ResultSetTest extends TabularDataReaderTestCase
{
    private Reader $csv;
    private Statement $stmt;
    /** @var list<list<string>> */
    private array $expected = [
        ['john', 'doe', 'john.doe@example.com'],
        ['jane', 'doe', 'jane.doe@example.com'],
    ];

    protected function setUp(): void
    {
        $tmp = tmpfile();
        foreach ($this->expected as $row) {
            fputcsv($tmp, $row, escape: '\\');
        }

        $this->csv = Reader::from($tmp);
        $this->stmt = new Statement();
    }

    protected function tearDown(): void
    {
        unset($this->csv, $this->stmt);
    }

    protected function tabularDataWithoutHeader(): TabularDataReader
    {
        return new ResultSet([
            ['date', 'temperature', 'place'],
            ['2011-01-01', '1', 'Galway'],
            ['2011-01-02', '-1', 'Galway'],
            ['2011-01-03', '0', 'Galway'],
            ['2011-01-01', '6', 'Berkeley'],
            ['2011-01-02', '8', 'Berkeley'],
            ['2011-01-03', '5', 'Berkeley'],
        ], []);
    }

    protected function tabularDataWithHeader(): TabularDataReader
    {
        return new ResultSet([
            ['2011-01-01', '1', 'Galway'],
            ['2011-01-02', '-1', 'Galway'],
            ['2011-01-03', '0', 'Galway'],
            ['2011-01-01', '6', 'Berkeley'],
            ['2011-01-02', '8', 'Berkeley'],
            ['2011-01-03', '5', 'Berkeley'],
        ], ['date', 'temperature', 'place']);
    }

    public function testSelectionUsesOriginalPositionsAndKeepsRowKeys(): void
    {
        $result = new ResultSet([
            3 => ['a', 'b', 'c', 'extra'],
            8 => ['d'],
        ], ['id', 'name', '2025']);

        $selected = $result->select('2025', 0, 'id');
        self::assertSame(['2025', 'id'], $selected->getHeader());
        self::assertSame([
            3 => [2025 => 'c', 'id' => 'a'],
            8 => [2025 => null, 'id' => 'd'],
        ], iterator_to_array($selected));
        self::assertSame([3 => [2025 => 'c'], 8 => [2025 => null]], iterator_to_array($selected->selectAllExcept('id')));
    }

    public function testExcludingAllColumnsKeepsEmptyRecords(): void
    {
        $result = new ResultSet([2 => ['a', 'b'], 5 => ['c']], ['id', 'name']);
        $selected = $result->selectAllExcept(0, 'name');

        self::assertSame([], $selected->getHeader());
        self::assertSame([2 => [], 5 => []], iterator_to_array($selected));
    }

    public function testSelectionRespectsAnOverriddenIterator(): void
    {
        $result = new class ([], ['id', 'name']) extends ResultSet {
            public function getIterator(): Iterator
            {
                return new ArrayIterator([4 => ['id' => '7', 'name' => 'Jane']]);
            }
        };

        self::assertSame([4 => ['name' => 'Jane']], iterator_to_array($result->select('name')));
        self::assertSame([4 => ['name' => 'Jane']], iterator_to_array($result->selectAllExcept('id')));
    }

    public function testFetchColumnWithHeaderAndIndexedRecords(): void
    {
        $result = new ResultSet($this->expected, ['firstname', 'lastname', 'email']);

        self::assertSame(['john', 'jane'], [...$result->fetchColumn('firstname')]);
        self::assertSame(['doe', 'doe'], [...$result->fetchColumn(1)]);
    }

    public function testFetchColumnPreservesKeysAndSkipsMissingAndNullFields(): void
    {
        $result = new ResultSet([2 => [''], 3 => [], 5 => [null], 8 => ['0']]);

        self::assertSame([2 => '', 8 => '0'], iterator_to_array($result->fetchColumn()));
    }

    public function testFetchPairsPreservesRepeatedKeysAndMissingValues(): void
    {
        $result = new ResultSet([['a', '0'], [null, 'skip'], [], ['a'], ['', '']]);
        $pairs = [];
        foreach ($result->fetchPairs() as $key => $value) {
            $pairs[] = [$key, $value];
        }

        self::assertSame([['a', '0'], ['a', null], ['', '']], $pairs);
    }

    public function testFetchPairsWithHeaderAndIndexedRecords(): void
    {
        $result = new ResultSet($this->expected, ['firstname', 'lastname', 'email']);

        self::assertSame(['john' => 'doe', 'jane' => 'doe'], [...$result->fetchPairs('firstname', 1)]);
    }

    public function testFilter(): void
    {
        $func2 = fn (array $row): bool => !in_array('john', $row, true);

        $stmt = (new Statement())->where(fn (array $row): bool => !in_array('jane', $row, true));

        $result1 = $stmt->process($this->csv);
        $result2 = $stmt->where($func2)->process($result1);
        $result3 = $stmt->where($func2)->process($result2);

        self::assertNotContains(['jane', 'doe', 'jane.doe@example.com'], [...$result1]);
        self::assertCount(0, $result2);
        self::assertEquals($result3, $result2);
    }

    public function testFilterWithClassFilterMethod(): void
    {
        $func2 = fn (array $row): bool => !in_array('john', $row, true);
        $result1 = $this->csv->filter(fn (array $row): bool => !in_array('jane', $row, true));
        $result2 = $result1->filter($func2);
        $result3 = $result2->filter($func2);

        self::assertNotContains(['jane', 'doe', 'jane.doe@example.com'], [...$result1]);
        self::assertCount(0, $result2);
        self::assertEquals($result3, $result2);
    }

    #[DataProvider('invalidFieldNameProvider')]
    public function testFetchColumnTriggersException(int|string $field): void
    {
        $this->expectException(InvalidArgument::class);

        $this->csv->setHeaderOffset(0);
        $resultSet = $this->stmt->process($this->csv);
        if (is_int($field)) {
            [...$resultSet->fetchColumn($field)];

            return;
        }

        [...$resultSet->fetchColumn($field)];
    }

    public static function invalidFieldNameProvider(): array
    {
        return [
            'invalid integer offset' => [24],
            'unknown column name' => ['fooBar'],
        ];
    }

    public function testFetchColumnTriggersOutOfRangeException(): void
    {
        $this->expectException(InvalidArgument::class);

        $this->csv->setHeaderOffset(0);
        [...$this->stmt->process($this->csv)->fetchColumn(-1)];
    }

    public function testFetchColumn(): void
    {
        self::assertContains('john', [...$this->stmt->process($this->csv)->fetchColumn(0)]);
        self::assertContains('jane', [...$this->stmt->process($this->csv)->fetchColumn(0)]);
    }

    public function testFetchColumnByNameTriggersException(): void
    {
        $this->expectException(InvalidArgument::class);
        $this->csv->setHeaderOffset(0);

        [...$this->stmt->process($this->csv)->fetchColumn('foobar')];
    }

    public function testFetchColumnByOffsetTriggersException(): void
    {
        $this->expectException(InvalidArgument::class);
        $this->csv->setHeaderOffset(0);

        [...$this->stmt->process($this->csv)->fetchColumn(24)];
    }

    public function testFetchColumnByOffsetTriggersOutOfRangeException(): void
    {
        $this->expectException(InvalidArgument::class);

        $this->csv->setHeaderOffset(0);

        [...$this->stmt->process($this->csv)->fetchColumn(-1)];
    }

    public function testFetchAssocWithRowIndex(): void
    {
        $arr = [
            ['A', 'B', 'C'],
            [1, 2, 3],
            ['D', 'E', 'F'],
            [6, 7, 8],
        ];

        $tmp = tmpfile();
        foreach ($arr as $row) {
            fputcsv($tmp, $row, escape: '\\');
        }

        $csv = Reader::from($tmp);
        $csv->setHeaderOffset(2);
        self::assertContains(
            ['D' => '6', 'E' => '7', 'F' => '8'],
            [...$this->stmt->process($csv)]
        );
    }

    public function testFetchColumnWithColumnName(): void
    {
        $source = Bom::Utf8->value.'"parent name","child name","title"
            "parentA","childA","titleA"';
        $csv = Reader::fromString($source);
        $csv->setHeaderOffset(0);

        self::assertContains('parentA', [...$this->stmt->process($csv)->fetchColumn('parent name')]);
    }

    public function testFetchColumnInconsistentColumnCSV(): void
    {
        $raw = [
            ['john', 'doe'],
            ['lara', 'croft', 'lara.croft@example.com'],
        ];

        $file = tmpfile();
        foreach ($raw as $row) {
            fputcsv($file, $row, escape: '\\');
        }
        $csv = Reader::from($file);
        $res = $this->stmt->process($csv)->fetchColumn(2);

        self::assertCount(1, [...$res]);
    }

    public function testFetchColumnEmptyCol(): void
    {
        $raw = [
            ['john', 'doe'],
            ['lara', 'croft'],
        ];

        $file = tmpfile();
        foreach ($raw as $row) {
            fputcsv($file, $row, escape: '\\');
        }
        $csv = Reader::from($file);
        $res = $this->stmt->process($csv)->fetchColumn(2);
        self::assertCount(0, [...$res]);
    }

    public function testfetchOne(): void
    {
        self::assertSame($this->expected[0], $this->stmt->process($this->csv)->first());
        self::assertSame($this->expected[1], $this->stmt->process($this->csv)->nth(1));
        self::assertSame([], $this->stmt->process($this->csv)->nth(35));
    }

    public function testFetchOneTriggersException(): void
    {
        $this->expectException(InvalidArgument::class);
        $this->stmt->process($this->csv)->nth(-5);
    }

    /**
     * @param array<array<string>> $expected
     */
    #[DataProvider('fetchPairsDataProvider')]
    public function testFetchPairsIteratorMode(int|string $index, int|string $item, array $expected): void
    {
        $iterator = $this->stmt->process($this->csv)->fetchPairs($index, $item);
        /** @var string $key */
        foreach ($iterator as $key => $value) {
            /** @var array<string> $res */
            $res = current($expected);
            self::assertSame($value, $res[$key]);
            next($expected);
        }
    }

    public static function fetchPairsDataProvider(): array
    {
        return [
            'default values' => [
                'index' => 0,
                'item' => 1,
                'expected' => [
                    ['john' => 'doe'],
                    ['jane' => 'doe'],
                ],
            ],
            'changed key order' => [
                'index' => 1,
                'item' => 0,
                'expected' => [
                    ['doe' => 'john'],
                    ['doe' => 'jane'],
                ],
            ],
        ];
    }

    public function testFetchPairsWithInvalidOffset(): void
    {
        self::assertCount(0, [...$this->stmt->process($this->csv)->fetchPairs(10, 1)]);
    }

    public function testFetchPairsWithInvalidValue(): void
    {
        $res = $this->stmt->process($this->csv)->fetchPairs(0, 15);
        foreach ($res as $value) {
            self::assertNull($value);
        }
    }

    public function testGetHeader(): void
    {
        $expected = ['firstname', 'lastname', 'email'];
        self::assertSame([], $this->stmt->process($this->csv)->getHeader());
        self::assertSame($expected, $this->stmt->process($this->csv, $expected)->getHeader());
        $this->csv->setHeaderOffset(0);
        self::assertSame($this->expected[0], $this->stmt->process($this->csv)->getHeader());
        self::assertSame($expected, $this->stmt->process($this->csv, $expected)->getHeader());
    }

    public function testGetRecords(): void
    {
        $result = $this->stmt->process($this->csv);
        self::assertEquals($result->getIterator(), $result->getRecords());
    }

    public function testJsonSerialize(): void
    {
        $expected = [
            ['First Name', 'Last Name', 'E-mail'],
            ['john', 'doe', 'john.doe@example.com'],
            ['jane', 'doe', 'jane.doe@example.com'],
        ];

        $tmp = tmpfile();
        foreach ($expected as $row) {
            fputcsv($tmp, $row, escape: '\\');
        }

        $reader = Reader::from($tmp)->setHeaderOffset(0);
        $result = (new Statement())->offset(1)->limit(1)->process($reader);
        self::assertSame(
            '[{"First Name":"jane","Last Name":"doe","E-mail":"jane.doe@example.com"}]',
            json_encode($result)
        );
    }

    public function testJsonSerializeWithHeaderAndIndexedRecords(): void
    {
        $result = new ResultSet([3 => ['jane', 'doe'], 5 => ['john']], ['firstname', 'lastname']);

        self::assertSame(
            '[{"firstname":"jane","lastname":"doe"},{"firstname":"john","lastname":null}]',
            json_encode($result)
        );
    }

    public function testHeaderThrowsExceptionOnError(): void
    {
        $this->expectException(SyntaxError::class);
        $csv = Reader::fromString(
            'field1,field1,field3
            1,2,3
            4,5,6'
        );
        $csv->setDelimiter(',');
        $resultSet = (new Statement())->process($csv);
        (new Statement())->process($resultSet, ['foo', 'foo']);
    }

    public function testHeaderThrowsExceptionOnInvalidColumnNames(): void
    {
        $this->expectException(SyntaxError::class);
        $csv = Reader::fromString(
            'field1,field1,field3
            1,2,3
            4,5,6'
        );
        $csv->setDelimiter(',');
        $resultSet = (new Statement())->process($csv);
        (new Statement())->process($resultSet, ['foo', 3]); /* @phpstan-ignore-line */
    }

    public function testOrderBy(): void
    {
        $calculated = (new Statement())->process($this->csv)->sorted(fn (array $rowA, array $rowB): int => strcmp((string) $rowA[0], (string) $rowB[0])); /* @phpstan-ignore cast.string, cast.string */

        self::assertSame(array_reverse($this->expected), array_values([...$calculated]));
    }

    public function testOrderByWithEquity(): void
    {
        $calculated = (new Statement())->process($this->csv)->sorted(fn (array $rowA, array $rowB): int => strlen((string) $rowA[0]) <=> strlen((string) $rowB[0])); /* @phpstan-ignore cast.string, cast.string */

        self::assertSame($this->expected, array_values([...$calculated]));
    }

    public function testHeaderMapperOnResultSet(): void
    {
        $results = (new Statement())
            ->process($this->csv)
            ->getRecords([2 => 'e-mail', 1 => 'lastname', 33 => 'does not exists']);

        self::assertSame([
            'e-mail' => 'john.doe@example.com',
            'lastname' => 'doe',
            'does not exists' => null,
        ], [...$results][0]);
    }

    public function testHeaderMapperOnResultSetAlwaysUsesTheColumnOffset(): void
    {
        $csv = <<<CSV
firstname,lastname,e-mail
john,doe,john.doe@example.com
jane,doe,jane.doe@example.com
CSV;
        $reader = Reader::fromString($csv)
            ->setHeaderOffset(0);

        $resultSet = (new Statement())->process($reader);

        self::assertSame(
            ['nom de famille' => 'doe', 'prenom' => 'john', 'e-mail' => 'john.doe@example.com'],
            [...$resultSet->getRecords([1 => 'nom de famille', 0 => 'prenom', 2 => 'e-mail'])][0]
        );
    }

    public function testHeaderMapperOnResultSetAlwaysIgnoreTheColumnName(): void
    {
        $csv = <<<CSV
firstname,lastname,e-mail
john,doe,john.doe@example.com
jane,doe,jane.doe@example.com
CSV;
        $reader = Reader::fromString($csv)
            ->setHeaderOffset(0);

        $this->expectException(SyntaxError::class);
        [...(new Statement())
            ->process($reader)
            ->getRecords(['lastname' => 'nom de famille', 'firstname' => 'prenom', 'e-mail' => 'e-mail'])]; /* @phpstan-ignore-line */
    }

    public function testChunkByIssue524(): void
    {
        $csv = <<<CSV
firstname,lastname,e-mail
john,doe,john.doe@example.com
jane,doe,jane.doe@example.com
jose,doe,jose.doe@example.com
jeny,doe,jeny.doe@example.com
jack,doe,jack.doe@example.com
CSV;
        $reader = Reader::fromString($csv)->setHeaderOffset(0);

        $total = [];
        foreach ($reader->chunkBy(2) as $row) {
            $total[] = count($row);
        }

        self::assertSame([2, 2, 1], $total);
    }

    public function testGetRecordsAsObjectWithAnUnorderedHeaderMapper(): void
    {
        $person = new class () {
            public string $id;
            public string $name;
        };

        $first = [...ResultSet::from(Reader::fromString('1,x,ann'))->getRecordsAsObject($person::class, [2 => 'name', 0 => 'id'])][0];

        self::assertInstanceOf($person::class, $first);
        self::assertSame('1', $first->id);
        self::assertSame('ann', $first->name);
    }

    public function testPositionalAsObjectMethodsMapColumnsBeyondTheResultSetHeader(): void
    {
        $result = new ResultSet([
            ['1', 'first', 'ada'],
            ['2', 'second', 'grace'],
        ], ['id']);
        $person = new class () {
            public ?string $name;
        };

        $first = $result->firstAsObject($person::class, [2 => 'name']);
        $second = $result->nthAsObject(1, $person::class, [2 => 'name']);
        $last = $result->lastAsObject($person::class, [2 => 'name']);

        self::assertInstanceOf($person::class, $first);
        self::assertSame('ada', $first->name);
        self::assertInstanceOf($person::class, $second);
        self::assertSame('grace', $second->name);
        self::assertInstanceOf($person::class, $last);
        self::assertSame('grace', $last->name);
    }

    public function testPositionalAsObjectMethodsDistinguishEmptyRecordsFromMissingRecords(): void
    {
        $reader = Reader::fromString("row\n\nlast")->includeEmptyRecords();
        $result = (new Statement())->process($reader);
        $person = new class () {
            public ?string $name;
        };

        $empty = $result->nthAsObject(1, $person::class, ['name']);
        $lastEmpty = (new ResultSet([['row'], []]))->lastAsObject($person::class, ['name']);

        self::assertInstanceOf($person::class, $empty);
        self::assertNull($empty->name);
        self::assertNull($result->nthAsObject(3, $person::class, ['name']));
        self::assertInstanceOf($person::class, $lastEmpty);
        self::assertNull($lastEmpty->name);
        self::assertNull((new ResultSet())->lastAsObject($person::class, ['name']));
    }
}
