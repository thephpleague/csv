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
use CallbackFilterIterator;
use Iterator;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\DoesNotPerformAssertions;
use PHPUnit\Framework\Attributes\Group;
use SplFileObject;

use function array_keys;
use function array_reverse;
use function array_values;
use function count;
use function fclose;
use function fopen;
use function fputcsv;
use function in_array;
use function is_array;
use function iterator_to_array;
use function json_encode;
use function tmpfile;
use function unlink;

#[Group('reader')]
final class ReaderTest extends TabularDataReaderTestCase
{
    private Reader $csv;
    private array $expected = [
        ['john', 'doe', 'john.doe@example.com', '0123456789'],
        ['jane', 'doe', 'jane.doe@example.com'],
    ];

    protected function setUp(): void
    {
        $tmp = tmpfile();
        foreach ($this->expected as $row) {
            fputcsv(stream: $tmp, fields: $row, escape: '\\');
        }

        $this->csv = Reader::from($tmp);
    }

    protected function tearDown(): void
    {
        unset($this->csv);
    }

    protected function tabularDataWithoutHeader(): TabularDataReader
    {
        $csv = <<<CSV
date,temperature,place
2011-01-01,1,Galway
2011-01-02,-1,Galway
2011-01-03,0,Galway
2011-01-01,6,Berkeley
2011-01-02,8,Berkeley
2011-01-03,5,Berkeley
CSV;

        return Reader::fromString($csv);
    }

    protected function tabularDataWithHeader(): TabularDataReader
    {
        $csv = <<<CSV
date,temperature,place
2011-01-01,1,Galway
2011-01-02,-1,Galway
2011-01-03,0,Galway
2011-01-01,6,Berkeley
2011-01-02,8,Berkeley
2011-01-03,5,Berkeley
CSV;

        return Reader::fromString($csv)->setHeaderOffset(0);
    }

    public function testReaderWithEmptyEscapeChar1(): void
    {
        $source = <<<EOF
Year,Make,Model,Description,Price
1997,Ford,E350,"ac, abs, moon",3000.00
1999,Chevy,"Venture ""Extenéded Edition""","",4900.00
1999,Chevy,"Venture ""Extended Edition, Very Large""",,5000.00
1996,Jeep,Grand Cherokee,"MUST SELL!
air, moon roof, loaded",4799.00
EOF;
        $csv = Reader::fromString($source);
        $csv->setEscape('');
        self::assertCount(5, $csv);
        $csv->setHeaderOffset(0);
        self::assertCount(4, $csv);
    }

    public function testReaderWithEmptyEscapeChar2(): void
    {
        $source = '"parent name","child name","title"
            "parentA","childA","titleA"';
        $csv = Reader::fromString($source);
        $csv->setEscape('');
        self::assertCount(2, $csv);
        $csv->setHeaderOffset(0);
        self::assertCount(1, $csv);
    }

    public function testGetIterator(): void
    {
        $this->csv->setHeaderOffset(0);
        foreach ($this->csv as $record) {
            self::assertCount(4, $record);
        }

        $this->csv->setHeaderOffset(1);
        foreach ($this->csv as $record) {
            self::assertCount(3, $record);
        }

        $this->csv->setHeaderOffset(null);
        foreach ($this->csv->getRecords() as $record) {
            self::assertContains(count($record), [3, 4]);
        }
    }

    public function testCombineHeader(): void
    {
        $this->csv->setHeaderOffset(1);
        foreach ($this->csv as $record) {
            self::assertSame(['jane', 'doe', 'jane.doe@example.com'], array_keys($record));
        }
    }

    public function testGetHeader(): void
    {
        $this->csv->setHeaderOffset(1);
        self::assertSame(1, $this->csv->getHeaderOffset());
        self::assertSame($this->expected[1], $this->csv->getHeader());

        $this->csv->setHeaderOffset(null);
        self::assertNull($this->csv->getHeaderOffset());
        self::assertSame([], $this->csv->getHeader());
    }

    public function testCall(): void
    {
        $raw = [
            ['firstname', 'lastname'],
            ['john', 'doe'],
            ['lara', 'croft'],
            ['bruce', 'wayne'],
            ['clarck', 'kent'],
        ];

        $file = tmpfile();
        foreach ($raw as $row) {
            fputcsv($file, $row, escape: '\\');
        }
        $csv = Reader::from($file);
        $csv->setHeaderOffset(0);

        $res = (new Statement())->process($csv);
        self::assertEquals($csv->nth(3), $res->nth(3));
        self::assertEquals($csv->nth(3, ['first', 'last']), $res->nth(3, ['first', 'last']));
        self::assertEquals($csv->fetchColumn('firstname'), $res->fetchColumn('firstname'));
        self::assertEquals($csv->fetchColumn(1), $res->fetchColumn(1));
        self::assertEquals($csv->fetchPairs('lastname', 0), $res->fetchPairs('lastname', 0));
    }

    public function testHeaderThrowsExceptionOnError(): void
    {
        $csv = Reader::fromString(
            'field1,field1,field3
            1,2,3
            4,5,6'
        );
        $csv->setHeaderOffset(0);
        self::assertSame(['field1', 'field1', 'field3'], $csv->getHeader());

        $this->expectExceptionObject(SyntaxError::dueToDuplicateHeaderColumnNames(['field1']));

        $res = [...$csv];
    }

    public function testLastRejectsDuplicateHeaderNames(): void
    {
        $csv = Reader::fromString("id,id\n1,2")->setHeaderOffset(0);

        $this->expectExceptionObject(SyntaxError::dueToDuplicateHeaderColumnNames(['id']));

        $csv->last();
    }

    public function testHeaderThrowsExceptionOnEmptyLine(): void
    {
        $str = <<<EOF
foo,bar,baz


1,2,3
EOF;
        $csv = Reader::fromString($str);
        $csv->setHeaderOffset(2);
        try {
            $csv->getHeader();
        } catch (SyntaxError $exception) {
            self::assertSame([], $exception->duplicateColumnNames());
        }
    }

    public function testHeaderThrowsIfItContainsNonStringNames(): void
    {
        $this->expectException(SyntaxError::class);

        [...$this->csv->getRecords(['field1', 2, 'field3'])]; /* @phpstan-ignore-line */
    }

    /**
     * @param array<string> $record
     */
    #[DataProvider('validBOMSequences')]
    public function testStripBOM(array $record, string $expected_bom, string $expected): void
    {
        /** @var resource $fp */
        $fp = fopen('php://temp', 'r+');
        fputcsv($fp, $record, escape: '');
        $csv = Reader::from($fp);
        self::assertSame($expected_bom, $csv->getInputBOM());
        foreach ($csv as $row) {
            self::assertSame($expected, $row[0]);
        }
        $csv = null;
        fclose($fp);
        $fp = null;
    }

    public static function validBOMSequences(): array
    {
        return [
            'withBOM' => [
                [Bom::Utf16Le->value.'john', 'doe', 'john.doe@example.com'],
                Bom::Utf16Le->value,
                'john',
            ],
            'withDoubleBOM' =>  [
                [Bom::Utf16Le->value.Bom::Utf16Le->value.'john', 'doe', 'john.doe@example.com'],
                Bom::Utf16Le->value,
                Bom::Utf16Le->value.'john',
            ],
            'withoutBOM' => [
                ['john', 'doe', 'john.doe@example.com'],
                '',
                'john',
            ],
        ];
    }

    public function testStripBOMWithEnclosure(): void
    {
        $source = Bom::Utf8->value.'"parent name","child name","title"
            "parentA","childA","titleA"';
        $csv = Reader::fromString($source);
        $csv->setHeaderOffset(0);
        $expected = ['parent name' => 'parentA', 'child name' => 'childA', 'title' => 'titleA'];
        foreach ($csv->getRecords() as $record) {
            self::assertSame($expected, $record);
        }
    }

    public function testStripNoBOM(): void
    {
        $source = '"parent name","child name","title"
            "parentA","childA","titleA"';
        $csv = Reader::fromString($source);
        $csv->setHeaderOffset(0);
        $expected = ['parent name' => 'parentA', 'child name' => 'childA', 'title' => 'titleA'];
        foreach ($csv->getRecords() as $record) {
            self::assertSame($expected, $record);
        }
    }

    public function testChangingInputBOMHandlingRefreshesTheHeader(): void
    {
        $bom = Bom::Utf8->value;
        $reader = Reader::fromString($bom."id,name\n42,Ada")->setHeaderOffset(0);

        self::assertSame(['id', 'name'], $reader->getHeader());
        $reader->includeInputBOM();
        self::assertSame([$bom.'id', 'name'], $reader->getHeader());
        $reader->skipInputBOM();
        self::assertSame(['id' => '42', 'name' => 'Ada'], $reader->first());
    }

    public function testChangingInputBOMHandlingRefreshesTheRecordCount(): void
    {
        $reader = Reader::fromString(Bom::Utf8->value."\nid,name\n42,Ada")->setHeaderOffset(1);

        self::assertCount(1, $reader);
        $reader->includeInputBOM();
        self::assertCount(2, $reader);
        $reader->skipInputBOM();
        self::assertCount(1, $reader);
    }

    public function testDisablingBOMStripping(): void
    {
        $expected_record = [Bom::Utf16Le->value.'john', 'doe', 'john.doe@example.com'];
        /** @var resource $fp */
        $fp = fopen('php://temp', 'r+');
        fputcsv($fp, $expected_record, escape: '');
        $csv = Reader::from($fp);
        $csv->includeInputBOM();
        self::assertSame(Bom::Utf16Le->value, $csv->getInputBOM());
        foreach ($csv as $record) {
            self::assertSame($expected_record, $record);
        }
        $csv = null;
        fclose($fp);
        $fp = null;
    }

    #[DataProvider('appliedFlagsProvider')]
    public function testAppliedFlags(int $flag, int $fetch_count): void
    {
        $path = __DIR__.'/../test_files/tmp.txt';
        $obj  = new SplFileObject($path, 'w+');
        $obj->fwrite("1st\n2nd\n");
        $obj->setFlags($flag);
        $reader = Reader::from($obj);
        self::assertCount($fetch_count, $reader);
        $reader = null;
        $obj = null;
        unlink($path);
    }

    public static function appliedFlagsProvider(): array
    {
        return [
            'NONE' => [0, 2],
            'DROP_NEW_LINE' => [SplFileObject::READ_AHEAD | SplFileObject::DROP_NEW_LINE, 2],
            'READ_AHEAD' => [SplFileObject::READ_AHEAD, 2],
            'SKIP_EMPTY' => [SplFileObject::SKIP_EMPTY, 2],
            'READ_AHEAD|DROP_NEW_LINE' => [SplFileObject::READ_AHEAD | SplFileObject::DROP_NEW_LINE, 2],
            'READ_AHEAD|SKIP_EMPTY' => [SplFileObject::READ_AHEAD | SplFileObject::SKIP_EMPTY, 2],
            'DROP_NEW_LINE|SKIP_EMPTY' => [SplFileObject::DROP_NEW_LINE | SplFileObject::SKIP_EMPTY, 2],
            'READ_AHEAD|DROP_NEW_LINE|SKIP_EMPTY' => [SplFileObject::READ_AHEAD | SplFileObject::DROP_NEW_LINE | SplFileObject::SKIP_EMPTY, 2],
        ];
    }

    public function testIncludingEmptyRecordsDoesNotAddARecordAtTheEndOfAFileObject(): void
    {
        $path = __DIR__.'/../test_files/tmp.txt';
        $obj  = new SplFileObject($path, 'w+');
        $obj->fwrite("1st\n\n2nd\n");
        $reader = Reader::from($obj)->includeEmptyRecords();
        self::assertCount(3, $reader);
        self::assertSame([['1st'], [], ['2nd']], [...$reader]);
        self::assertSame([['1st'], [], ['2nd']], [...$reader->includeInputBOM()]);
        $reader = null;
        $obj = null;
        unlink($path);
    }

    public function testGetHeaderThrowsExceptionWithNegativeOffset(): void
    {
        $this->expectException(InvalidArgument::class);
        $this->csv->setHeaderOffset(-3)->getRecords();
    }

    public function testGetHeaderThrowsExceptionWithSplFileObject(): void
    {
        $this->expectException(SyntaxError::class);
        $this->csv->setHeaderOffset(23)->getRecords();
    }

    public function testGetHeaderThrowsExceptionWithStreamObject(): void
    {
        $this->expectException(SyntaxError::class);

        /** @var resource $tmp */
        $tmp = fopen('php://temp', 'r+');
        foreach ($this->expected as $row) {
            fputcsv($tmp, $row, escape: '');
        }

        $csv = Reader::from($tmp);
        $csv->setHeaderOffset(23)->getRecords();
    }

    public function testSetHeaderThrowsExceptionOnWrongInputRange(): void
    {
        $this->expectException(InvalidArgument::class);

        $this->csv->setHeaderOffset(-1);
    }

    public function testMapRecordsFields(): void
    {
        $keys = ['firstname', 'lastname', 'email'];
        foreach ($this->csv->getRecords($keys) as $record) {
            self::assertSame($keys, array_keys($record));
        }
    }

    public function testJsonSerialize(): void
    {
        $expected = [
            ['First Name', 'Last Name', 'E-mail'],
            ['jane', 'doe', 'jane.doe@example.com'],
        ];

        $tmp = tmpfile();
        foreach ($expected as $row) {
            fputcsv($tmp, $row, escape: '\\');
        }

        $reader = Reader::from($tmp)->setHeaderOffset(0);
        self::assertSame(
            '[{"First Name":"jane","Last Name":"doe","E-mail":"jane.doe@example.com"}]',
            json_encode($reader)
        );
    }

    public function testCreateFromPath(): void
    {
        $csv = Reader::from(__DIR__.'/../test_files/foo_readonly.csv');
        self::assertCount(1, $csv);
    }

    #[DataProvider('sourceProvider')]
    public function testSkippingEmptyRecords(
        Reader $reader,
        array $expected_with_skipping,
        array $expected_with_preserving,
        array $expected_with_skipping_with_header,
        array $expected_with_preserving_with_header
    ): void {
        self::assertFalse($reader->isEmptyRecordsIncluded());
        self::assertCount(count($expected_with_skipping), $reader);
        foreach ($reader as $offset => $record) {
            self::assertSame($expected_with_skipping[$offset], $record);
        }

        $reader->includeEmptyRecords();
        self::assertTrue($reader->isEmptyRecordsIncluded());
        self::assertCount(count($expected_with_preserving), $reader);
        foreach ($reader as $offset => $record) {
            self::assertSame($expected_with_preserving[$offset], $record);
        }

        $reader->setHeaderOffset(0);
        self::assertTrue($reader->isEmptyRecordsIncluded());
        self::assertCount(count($expected_with_preserving_with_header), $reader);
        foreach ($reader as $offset => $record) {
            self::assertSame($expected_with_preserving_with_header[$offset], $record);
        }

        $reader->skipEmptyRecords();
        self::assertFalse($reader->isEmptyRecordsIncluded());
        self::assertCount(count($expected_with_skipping_with_header), $reader);
        foreach ($reader as $offset => $record) {
            self::assertSame($expected_with_skipping_with_header[$offset], $record);
        }
    }

    public static function sourceProvider(): array
    {
        $source = <<<EOF
"parent name","child name","title"


"parentA","childA","titleA"
EOF;
        $expected_with_preserving = [
            0 => ['parent name', 'child name', 'title'],
            1 => [],
            2 => [],
            3 => ['parentA', 'childA', 'titleA'],
        ];

        $expected_with_preserving_with_header = [
            1 => ['parent name' => null, 'child name' => null, 'title' => null],
            2 => ['parent name' => null, 'child name' => null, 'title' => null],
            3 => ['parent name' => 'parentA', 'child name' => 'childA', 'title' => 'titleA'],
        ];

        $expected_with_skipping = [
            0 => ['parent name', 'child name', 'title'],
            3 => ['parentA', 'childA', 'titleA'],
        ];

        $expected_with_skipping_with_header = [
            3 => ['parent name' => 'parentA', 'child name' => 'childA', 'title' => 'titleA'],
        ];

        $rsrc = tmpfile();
        fwrite($rsrc, $source);

        return [
            'FileObject' => [
                Reader::from($rsrc),
                $expected_with_skipping,
                $expected_with_preserving,
                $expected_with_skipping_with_header,
                $expected_with_preserving_with_header,
            ],
            'Stream' => [
                Reader::fromString($source),
                $expected_with_skipping,
                $expected_with_preserving,
                $expected_with_skipping_with_header,
                $expected_with_preserving_with_header,
            ],
            'FileObject with empty escape char' =>  [
                Reader::from($rsrc)->setEscape(''),
                $expected_with_skipping,
                $expected_with_preserving,
                $expected_with_skipping_with_header,
                $expected_with_preserving_with_header,
            ],
            'Stream with empty escape char' => [
                Reader::fromString($source)->setEscape(''),
                $expected_with_skipping,
                $expected_with_preserving,
                $expected_with_skipping_with_header,
                $expected_with_preserving_with_header,
            ],
        ];
    }

    public function testRemovingEmptyRecordsWhenBOMStringIsPresent(): void
    {
        $bom = Bom::Utf8->value;
        $text = <<<CSV
$bom
column 1,column 2,column 3
cell11,cell12,cell13
CSV;
        $csv = Reader::fromString($text);
        $csv->setHeaderOffset(1);

        self::assertCount(1, $csv);
        self::assertSame([
            'column 1' => 'cell11',
            'column 2' => 'cell12',
            'column 3' => 'cell13',
        ], $csv->first());
        self::assertSame([
            'col1' => 'cell11',
            'col2' => 'cell12',
            'col3' => 'cell13',
        ], $csv->first(['col1', 'col2', 'col3']));

        $csv->includeEmptyRecords();

        self::assertCount(2, $csv);
        self::assertSame([
            'column 1' => null,
            'column 2' => null,
            'column 3' => null,
        ], $csv->first());
    }

    public function testRemovingEmptyRecordsWithoutBOMString(): void
    {
        $text = <<<CSV

column 1,column 2,column 3
cell11,cell12,cell13
CSV;
        $csv = Reader::fromString($text);
        $csv->setHeaderOffset(1);

        self::assertCount(1, $csv);
        self::assertSame([
            'column 1' => 'cell11',
            'column 2' => 'cell12',
            'column 3' => 'cell13',
        ], $csv->first());

        $csv->includeEmptyRecords();

        self::assertCount(2, $csv);
        self::assertSame([
            'column 1' => null,
            'column 2' => null,
            'column 3' => null,
        ], $csv->first());
    }

    public function testGetHeaderThrowsIfTheFirstRecordOnlyContainsBOMString(): void
    {
        $bom = Bom::Utf8->value;
        $text = <<<CSV
$bom
column 1,column 2,column 3
cell11,cell12,cell13
CSV;
        $csv = Reader::fromString($text);
        $csv->setHeaderOffset(0);

        $this->expectException(Exception::class);
        $csv->getHeader();
    }

    public function testOrderBy(): void
    {
        $calculated = $this->csv->sorted(fn (array $rowA, array $rowB): int => strcmp((string) $rowA[0], (string) $rowB[0])); /* @phpstan-ignore-line */

        self::assertSame(array_reverse($this->expected), array_values([...$calculated]));
    }

    public function testEachPreservesOffsetsAndAppliesFormattersAddedDuringIteration(): void
    {
        $reader = Reader::fromString("id,name\n1,Jane\n\n2,John\n3,Ada")->setHeaderOffset(0);
        $seen = [];
        $completed = $reader->each(function (array $record, int|string $offset = 0) use ($reader, &$seen): bool {
            $seen[$offset] = $record;
            if (1 === $offset) {
                $reader->addFormatter(fn (array $row): array => ['alias' => $row['name']]);
            }

            return 3 !== $offset;
        });

        self::assertFalse($completed);
        self::assertSame([
            1 => ['id' => '1', 'name' => 'Jane'],
            3 => ['id' => 'John', 'name' => null],
        ], $seen);
    }

    public function testExistsStopsAtTheFirstMatchWithEmptyRecordsIncluded(): void
    {
        $reader = Reader::fromString("id\n1\n\n2")->setHeaderOffset(0)->includeEmptyRecords();
        $seen = [];
        $found = $reader->exists(function (array $record, int|string $offset = 0) use (&$seen): bool {
            $seen[] = $offset;

            return null === $record['id'];
        });

        self::assertTrue($found);
        self::assertSame([1, 2], $seen);
    }

    public function testReduceUsesOverriddenRecords(): void
    {
        $reader = CallbackReader::fromString("id\n1")->setHeaderOffset(0);
        $result = $reader->reduce(function (?array $carry, array $row, int|string $offset = 0): array {
            $carry[$offset] = $row;

            return $carry;
        }, []);

        self::assertSame([7 => ['id' => 'custom']], $result);
    }

    public function testOrderByWithEquity(): void
    {
        $calculated = $this->csv->sorted(fn (array $rowA, array $rowB): int => strlen((string) $rowA[0]) <=> strlen((string) $rowB[0]));  /* @phpstan-ignore-line */

        self::assertSame($this->expected, array_values([...$calculated]));
    }

    public function testRecordsApplyFormattersAddedAfterCreatingTheIteratorInOrder(): void
    {
        $reader = Reader::fromString("a\nb");
        $records = $reader->getRecords();
        $reader->addFormatter(fn (array $record): array => ['value' => $record[0]]);
        $reader->addFormatter(fn (array $record): array => [$record['value'], $record['value']]);

        self::assertSame([['a', 'a'], ['b', 'b']], iterator_to_array($records));
    }

    public function testHeaderFilteringPreservesCustomInnerIterator(): void
    {
        $reader = FilteredReader::fromString("id\nskip\nkeep");

        self::assertSame([2 => ['id' => 'keep']], iterator_to_array($reader->setHeaderOffset(0)));
    }

    public function testReaderFormatterUsesOffset(): void
    {
        $csv = <<<CSV
FirstName,LastName,Year
John,Doe,2001
Jane,Doe,2005
CSV;

        $reader = Reader::fromString($csv);
        $reader->setHeaderOffset(0);
        self::assertSame([
            [
                'FirstName' => 'John',
                'LastName' => 'Doe',
                'Year' => '2001',
            ],
            [
                'FirstName' => 'Jane',
                'LastName' => 'Doe',
                'Year' => '2005',
            ],
        ], [...$reader]);

        $reader->addFormatter(function (array $record): array {
            $record['Year'] = (int) $record['Year'];

            return $record;
        });

        self::assertSame([
            [
                'FirstName' => 'John',
                'LastName' => 'Doe',
                'Year' =>  2001,
            ],
            [
                'FirstName' => 'Jane',
                'LastName' => 'Doe',
                'Year' => 2005,
            ],
        ], [...$reader]);
    }

    /**
     * @param callable(array): array $formatter
     * @param array<string, int|string|null> $expected
     */
    #[DataProvider('formattersChangingTheFieldsProvider')]
    public function testFormattedValuesStayInTheirColumn(callable $formatter, array $expected): void
    {
        $reader = Reader::fromString("id,email,name\n7,ann@example.com,ann\n8,bob@example.com,bob")
            ->setHeaderOffset(0)
            ->addFormatter($formatter);

        $seen = [];
        $reader->each(function (array $record) use (&$seen): bool {
            $seen[] = $record;

            return true;
        });

        self::assertSame($expected, $seen[0]);
        self::assertSame($expected, $reader->slice(0, 1)->first());
        self::assertSame($expected, $reader->filter(fn (array $record): bool => in_array('ann', $record, true))->first());
        self::assertSame($expected, Buffer::from($reader)->first());
        self::assertSame(['name' => 'ann'], $reader->select('name')->first());
        self::assertSame([1 => 'ann', 2 => 'bob'], iterator_to_array($reader->fetchColumn('name')));
    }

    /**
     * @return iterable<string, array{formatter: callable(array): array, expected: array<string, int|string|null>}>
     */
    public static function formattersChangingTheFieldsProvider(): iterable
    {
        $unchanged = ['id' => '7', 'email' => 'ann@example.com', 'name' => 'ann'];

        yield 'a field is removed' => [
            'formatter' => fn (array $record): array => ['id' => $record['id'], 'name' => $record['name']],
            'expected' => ['id' => '7', 'email' => null, 'name' => 'ann'],
        ];

        yield 'a field is added at the start' => [
            'formatter' => fn (array $record): array => ['source' => 'csv', ...$record],
            'expected' => $unchanged,
        ];

        yield 'the fields are reordered' => [
            'formatter' => fn (array $record): array => array_reverse($record),
            'expected' => $unchanged,
        ];

        yield 'a field is renamed' => [
            'formatter' => fn (array $record): array => ['id' => $record['id'], 'mail' => $record['email'], 'name' => $record['name']],
            'expected' => $unchanged,
        ];

        yield 'the names are removed' => [
            'formatter' => fn (array $record): array => array_values($record),
            'expected' => $unchanged,
        ];
    }

    public function testGetRecordsAsObjectUsesTheFieldNamesOfTheFormattedRecord(): void
    {
        $reader = Reader::fromString("id,email,name\n7,ann@example.com,ann")
            ->setHeaderOffset(0)
            ->addFormatter(fn (array $record): array => ['id' => $record['id'], 'name' => $record['name']]);
        $person = new class () {
            public ?string $email;
            public string $name;
        };

        $first = [...$reader->getRecordsAsObject($person::class)][0];

        self::assertInstanceOf($person::class, $first);
        self::assertSame('ann', $first->name);
        self::assertNull($first->email);
    }

    public function testHeaderMapper(): void
    {
        $csv = <<<CSV
Abel,14,M,2004
Abiga,6,F,2004
Aboubacar,8,M,2004
Aboubakar,6,M,2004
CSV;
        $firstRow = [...Reader::fromString($csv)
            ->getRecords([3 => 'Year', 0 => 'Firstname', 1 => 'Count'])][0];
        self::assertSame(['Year' => '2004', 'Firstname' => 'Abel', 'Count' => '14'], $firstRow);
    }

    public function testFirstAsObjectAppliesTheHeaderMapperBeforeFormatting(): void
    {
        $reader = Reader::fromString("raw_name\nada")->setHeaderOffset(0);
        $reader->addFormatter(fn (array $record): array => is_string($record['name'] ?? null)
            ? ['name' => strtoupper($record['name'])]
            : $record);
        $person = new class () {
            public string $name;
        };

        $first = $reader->firstAsObject($person::class, ['name']);

        self::assertInstanceOf($person::class, $first);
        self::assertSame('ADA', $first->name);
    }

    public function testNthAsObjectMapsColumnsBeyondTheDocumentHeader(): void
    {
        $reader = Reader::fromString("id\n1,first,ada\n2,second,grace")->setHeaderOffset(0);
        $person = new class () {
            public ?string $name;
        };

        $second = $reader->nthAsObject(1, $person::class, [2 => 'name']);

        self::assertInstanceOf($person::class, $second);
        self::assertSame('grace', $second->name);
    }

    public function testNthAsObjectDistinguishesAnIncludedEmptyRecordFromAMissingRecord(): void
    {
        $reader = Reader::fromString("row\n\nlast")->includeEmptyRecords();
        $person = new class () {
            public ?string $name;
        };

        $empty = $reader->nthAsObject(1, $person::class, ['name']);

        self::assertInstanceOf($person::class, $empty);
        self::assertNull($empty->name);
        self::assertNull($reader->nthAsObject(3, $person::class, ['name']));
    }

    public function testGetRecordsAsObjectWithAnUnorderedHeaderMapper(): void
    {
        $person = new class () {
            public string $id;
            public string $name;
        };

        $first = [...Reader::fromString('1,x,ann')->getRecordsAsObject($person::class, [2 => 'name', 0 => 'id'])][0];

        self::assertInstanceOf($person::class, $first);
        self::assertSame('1', $first->id);
        self::assertSame('ann', $first->name);
    }

    public function testHeaderMapperFailsWithInvalidMapper(): void
    {
        $csv = <<<CSV
Abel,14,M,2004
Abiga,6,F,2004
Aboubacar,8,M,2004
Aboubakar,6,M,2004
CSV;
        $this->expectException(SyntaxError::class);

        Reader::fromString($csv)
            ->getRecords(['Annee' => 'Year', 'Prenom' => 'Firstname', 'Nombre' => 'Count']);
    }

    #[DoesNotPerformAssertions]
    public function testStreamWithFiltersDestructsGracefully(): void
    {
        /** @var resource $fp */
        $fp = fopen('php://temp', 'r+');
        fputcsv($fp, ['abc', '123'], escape: '');

        $csv = Reader::from($fp);
        $csv->appendStreamFilterOnRead('convert.iconv.UTF-8/UTF-16');

        // An explicitly closed file handle makes the stream filter resources invalid
        fclose($fp);
    }

    public function test_handline_bom_expression_in_records_issue_586(): void
    {
        $bom = Bom::Utf8->value;
        $contents = [
            '"a,b",c' => ['a,b', 'c'],
            '"a'."\n".'b",c' => ['a'."\n".'b', 'c'],
        ];

        foreach ($contents as $content => $expected) {
            self::assertSame($expected, Reader::fromString($content)->first());
            self::assertSame($expected, Reader::fromString($bom.$content)->first());
        }
    }

    public function test_handline_bom_expression_in_heasders_issue_586(): void
    {
        $csv = Reader::fromString(Bom::Utf8->value.'"a,b",c'."\n".'1,2');
        $csv->setHeaderOffset(0);

        self::assertSame(['a,b', 'c'], $csv->getHeader());
    }
}

final class CallbackReader extends Reader
{
    public function getRecords(array $header = []): Iterator
    {
        return new ArrayIterator([7 => ['custom']]);
    }
}

final class FilteredReader extends Reader
{
    protected function getInnerIterator(): CallbackFilterIterator
    {
        return new CallbackFilterIterator($this->getSeekableIterator(), fn ($record): bool => is_array($record) && ['skip'] !== $record);
    }
}
