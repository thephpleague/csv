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
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

use function array_map;
use function fclose;
use function fopen;
use function tmpfile;

#[Group('writer')]
final class WriterTest extends TestCase
{
    private Writer $csv;

    protected function setUp(): void
    {
        $this->csv = Writer::from(tmpfile());
    }

    protected function tearDown(): void
    {
        /** @var resource $csv */
        $csv = fopen(__DIR__.'/../test_files/foo.csv', 'w');
        fputcsv(stream: $csv, fields: ['john', 'doe', 'john.doe@example.com'], escape:'');
        unset($this->csv);
    }

    public function testFlushThreshold(): void
    {
        $this->csv->setFlushThreshold(12);
        self::assertSame(12, $this->csv->getFlushThreshold());
        self::assertSame($this->csv, $this->csv->setFlushThreshold(12));
    }

    public function testFlushThresholdThrowsException(): void
    {
        $this->csv->setFlushThreshold(1);
        $this->expectException(InvalidArgument::class);
        $this->csv->setFlushThreshold(0);
    }

    public function testSupportsStreamFilter(): void
    {
        $csv = Writer::from(__DIR__.'/../test_files/foo.csv');

        self::assertTrue($csv->supportsStreamFilterOnWrite());

        $csv->setFlushThreshold(3);
        $csv->appendStreamFilterOnWrite('string.toupper');
        $csv->insertOne(['jane', 'doe', 'jane@example.com']);
        $csv->insertOne(['jane', 'doe', 'jane@example.com']);
        $csv->insertOne(['jane', 'doe', 'jane@example.com']);
        $csv->insertOne(['jane', 'doe', 'jane@example.com']);
        $csv->insertOne(['jane', 'doe', 'jane@example.com']);
        $csv->insertOne(['jane', 'doe', 'jane@example.com']);
        $csv->insertOne(['jane', 'doe', 'jane@example.com']);
        $csv->insertOne(['jane', 'doe', 'jane@example.com']);
        $csv->setFlushThreshold(null);

        self::assertStringContainsString('JANE,DOE,JANE@EXAMPLE.COM', $csv->toString());
    }

    public function testInsert(): void
    {
        $expected = [
            ['john', 'doe', 'john.doe@example.com'],
        ];
        foreach ($expected as $row) {
            $this->csv->insertOne($row);
        }
        self::assertStringContainsString('john,doe,john.doe@example.com', $this->csv->toString());
    }

    public function testInsertNormalFile(): void
    {
        $csv = Writer::from(__DIR__.'/../test_files/foo.csv', 'a+');
        $csv->insertOne(['jane', 'doe', 'jane.doe@example.com']);

        self::assertSame(Quoting::Minimal, $csv->getQuoting());
        self::assertStringContainsString('jane,doe,jane.doe@example.com', $csv->toString());
    }

    #[DataProvider('inputDataProvider')]
    public function testInsertThrowsExceptionOnError(array $record): void
    {
        $this->expectException(CannotInsertRecord::class);

        Writer::from(__DIR__.'/../test_files/foo.csv', 'r')->insertOne($record);
    }

    public static function inputDataProvider(): array
    {
        return [
            'normal record' => [['foo', 'bar']],
            'empty record' => [[]],
        ];
    }

    #[DataProvider('dataToSave')]
    public function testSave(iterable $argument, string $expected): void
    {
        $this->csv->insertAll($argument);
        self::assertStringContainsString($expected, $this->csv->toString());
    }

    public static function dataToSave(): array
    {
        $multipleArray = [
            ['john', 'doe', 'john.doe@example.com'],
        ];

        return [
            'array' => [$multipleArray, 'john,doe,john.doe@example.com'],
            'iterator' => [new ArrayIterator($multipleArray), 'john,doe,john.doe@example.com'],
        ];
    }

    public function testToString(): void
    {
        /** @var resource $fp */
        $fp = fopen('php://temp', 'r+');
        $csv = Writer::from($fp);
        $csv->setDelimiter('|');

        $expected = [
            ['john', 'doe', 'john.doe@example.com'],
            ['jane', 'doe', 'jane.doe@example.com'],
        ];

        foreach ($expected as $row) {
            $csv->insertOne($row);
        }

        $expected = "john|doe|john.doe@example.com\njane|doe|jane.doe@example.com\n";
        self::assertSame($expected, $csv->toString());
        $csv = null;
        fclose($fp);
        $fp = null;
    }

    public function testCustomNewline(): void
    {
        /** @var resource $resource */
        $resource = tmpfile();
        $csv = Writer::from($resource);
        self::assertSame("\n", $csv->getEndOfLine());
        $csv->setEndOfLine("\r\n");
        $csv->insertOne(['jane', 'doe']);
        self::assertSame("jane,doe\r\n", $csv->toString());
        $csv = null;
    }

    public function testForceEnclosure(): void
    {
        $collection = [
            [1, 2],
            ['value 2-0', 'value 2-1'],
            ['to"to', 'foo\"bar'],
        ];

        $writer = Writer::fromString();
        self::assertSame(Quoting::Minimal, $writer->getQuoting());

        $writer->setQuoting(Quoting::All);
        self::assertSame(Quoting::All, $writer->getQuoting());

        $writer->insertAll($collection);
        $csv = $writer->toString();

        self::assertStringContainsString('"1","2"'."\n", $csv);
        self::assertStringContainsString('"value 2-0","value 2-1"'."\n", $csv);
        self::assertStringContainsString('"to""to","foo\""bar"'."\n", $csv);

        $writer->setQuoting(Quoting::Minimal);
        self::assertSame(Quoting::Minimal, $writer->getQuoting());
    }

    /**
     * @param array<string> $record
     *
     * @see https://github.com/thephpleague/csv/issues/532
     */
    #[DataProvider('forceEnclosureEmptyEscapeProvider')]
    public function testForceEnclosureWithEmptyEscapeDoublesQuotes(string $expected, array $record): void
    {
        $writer = Writer::fromString();
        $writer->setEscape('');
        $writer->setQuoting(Quoting::All);
        $writer->insertOne($record);

        $csv = $writer->toString();
        self::assertSame($expected."\n", $csv);

        // the writer must be able to parse back its own output unchanged
        $reader = Reader::fromString($csv);
        $reader->setEscape('');
        self::assertSame([$record], [...$reader->getRecords()]);
    }

    public static function forceEnclosureEmptyEscapeProvider(): array
    {
        return [
            'embedded enclosure' => [
                'expected' => '"va""lue","b"',
                'record' => ['va"lue', 'b'],
            ],
            'consecutive enclosures' => [
                'expected' => '"a""""b","c"',
                'record' => ['a""b', 'c'],
            ],
            'enclosure and delimiter' => [
                'expected' => '"x""y,z","d"',
                'record' => ['x"y,z', 'd'],
            ],
            'delimiter only' => [
                'expected' => '"p,q","e"',
                'record' => ['p,q', 'e'],
            ],
            'embedded newline' => [
                'expected' => "\"li\nne\",\"f\"",
                'record' => ["li\nne", 'f'],
            ],
            'no special char' => [
                'expected' => '"plain","x"',
                'record' => ['plain', 'x'],
            ],
            'wrapped in enclosures' => [
                'expected' => '"""wrap""","l"',
                'record' => ['"wrap"', 'l'],
            ],
        ];
    }

    public function testForceEnclosureWithLegacyEscapeIsUnchanged(): void
    {
        $writer = Writer::fromString();
        $writer->setQuoting(Quoting::All);
        $writer->insertOne(['to"to', 'foo\"bar']);

        // the legacy non-empty escape path must keep doubling once, never twice
        self::assertSame('"to""to","foo\""bar"'."\n", $writer->toString());
    }

    public function test_security_fix_force_enclosure(): void
    {
        $record = ['a"b,INJECTED', 'col2'];
        $writer = Writer::fromString()->setQuoting(Quoting::All);

        $writer->insertOne($record);
        self::assertSame('"a""b,INJECTED","col2"'."\n", $writer->toString());

        $reader = Reader::fromString($writer->toString())
            ->setEscape('');

        self::assertSame($record, $reader->first());
    }

    public function test_non_numeric_enclosure(): void
    {
        $writer = Writer::fromString();

        self::assertSame(Quoting::Minimal, $writer->getQuoting());
        self::assertSame($writer, $writer->setQuoting(Quoting::NonNumeric));
        self::assertSame(Quoting::NonNumeric, $writer->getQuoting());
    }

    #[DataProvider('recordProvider')]
    public function test_insert_record_with_non_numeric_enclosure(
        array $record,
        string $expected,
        string $delimiter = ',',
        string $enclosure = '"',
    ): void {
        $writer = Writer::fromString();
        $writer->setDelimiter($delimiter);
        $writer->setEnclosure($enclosure);
        $writer->setQuoting(Quoting::NonNumeric);
        $writer->insertOne($record);

        self::assertSame($expected, $writer->toString());
    }

    public static function recordProvider(): iterable
    {
        yield 'integers' => [
            [123, 0, -456],
            "123,0,-456\n",
        ];

        yield 'floats' => [
            [12.34, -0.5, 1.0],
            "12.34,-0.5,1\n",
        ];

        yield 'numeric strings' => [
            ['123', '-456', '1.23', '1e3'],
            "123,-456,1.23,1e3\n",
        ];

        yield 'numeric strings with leading zeros' => [
            ['00001234', '0123'],
            "00001234,0123\n",
        ];

        yield 'non-numeric strings' => [
            ['hello', 'world'],
            "\"hello\",\"world\"\n",
        ];

        yield 'mixed values' => [
            [123, 'hello', 45.67, 'world'],
            "123,\"hello\",45.67,\"world\"\n",
        ];

        yield 'enclosure escaping' => [
            ['say "hello"'],
            "\"say \"\"hello\"\"\"\n",
        ];

        yield 'delimiter escaping' => [
            ['hello, world'],
            "\"hello, world\"\n",
        ];

        yield 'empty strings' => [
            [''],
            "\"\"\n",
        ];

        yield 'empty and numeric values' => [
            ['', 0, 'hello', ''],
            "\"\",0,\"hello\",\"\"\n",
        ];

        yield 'numeric string containing the delimiter' => [
            [' 42', '17'],
            "\" 42\" 17\n",
            ' ',
        ];

        yield 'number containing the enclosure' => [
            [-42, 17],
            "---42-,17\n",
            ',',
            '-',
        ];

        yield 'numeric values with forbidden control characters' => [
            ['', "0\0", "1\t", "2\n", "3\r", "4\v", "5\f", '   6', ''],
            "\"\",\"0\0\",\"1\t\",\"2\n\",\"3\r\",\"4\v\",\"5\f\",   6,\"\"\n",
        ];
    }

    public function test_insert_record_with_custom_delimiter_and_enclosure(): void
    {
        $writer = Writer::fromString();
        $writer->setDelimiter(';');
        $writer->setEnclosure("'");
        $writer->setQuoting(Quoting::NonNumeric);

        $writer->insertOne([123, 'hello', 'it\'s me']);

        self::assertSame("123;'hello';'it''s me'\n", $writer->toString());
    }

    public function testAddValidationRules(): void
    {
        $this->expectException(CannotInsertRecord::class);
        $this->csv->addValidator(fn (array $row): bool => false, 'func1');
        $this->csv->insertOne(['jane', 'doe']);
    }

    public function testFormatterRules(): void
    {
        $this->csv->addFormatter(fn (array $row): array => array_map(strtoupper(...), $row));
        $this->csv->insertOne(['jane', 'doe']);
        self::assertSame("JANE,DOE\n", $this->csv->toString());
    }

    public function testWriterTriggerExceptionWithNonSeekableStream(): void
    {
        $this->expectException(UnavailableStream::class);
        $writer = Writer::from('php://null', 'w');
        $writer->setEndOfLine("\r\n");
        $writer->insertOne(['foo', 'bar']);
    }

    /**
     * @see https://bugs.php.net/bug.php?id=43225
     * @see https://bugs.php.net/bug.php?id=74713
     * @see https://bugs.php.net/bug.php?id=55413
     */
    #[DataProvider('compliantRFC4180Provider')]
    public function testRFC4180WriterMode(string $expected, array $record): void
    {
        foreach (["\r\n", "\n", "\r"] as $eol) {
            $csv = Writer::fromString();
            $csv->setEndOfLine($eol);
            $csv->setEscape('');
            $csv->insertOne($record);
            self::assertSame($expected.$eol, $csv->toString());
        }
    }

    public static function compliantRFC4180Provider(): array
    {
        return [
            'bug #43225' => [
                'expected' => '"a\""",bbb',
                'record' => ['a\\"', 'bbb'],
            ],
            'bug #74713' => [
                'expected' => '"""@@"",""B"""',
                'record' => ['"@@","B"'],
            ],
            'bug #55413' => [
                'expected' => 'A,"Some ""Stuff""",C',
                'record' => ['A', 'Some "Stuff"', 'C'],
            ],
            'convert boolean' => [
                'expected' => ',"Some ""Stuff""",C',
                'record' => [false, 'Some "Stuff"', 'C'],
            ],
            'convert null value' => [
                'expected' => ',"Some ""Stuff""",C',
                'record' => [null, 'Some "Stuff"', 'C'],
            ],
            'bug #307' => [
                'expected' => '"a text string \\",...',
                'record' => ['a text string \\', '...'],
            ],
            'line starting with space' => [
                'expected' => '"  a",foo,bar',
                'record' => ['  a', 'foo', 'bar'],
            ],
            'line ending with space' => [
                'expected' => 'a,foo,"bar "',
                'record' => ['a', 'foo', 'bar '],
            ],
            'line containing space' => [
                'expected' => 'a,"foo bar",bar',
                'record' => ['a', 'foo bar', 'bar'],
            ],
            'multiline' => [
                'expected' => "a,\"foo bar\",\"multiline\r\nfield\",bar",
                'record' => ['a', 'foo bar', "multiline\r\nfield", 'bar'],
            ],
        ];
    }

    public function testEncloseAll(): void
    {
        /**
         * @see https://en.wikipedia.org/wiki/Comma-separated_values#Example
         */
        $records = [
            ['Year', 'Make', 'Model', 'Description', 'Price'],
            [1997, 'Ford', 'E350', 'ac,abs,moon', '3000.00'],
            [1999, 'Chevy', 'Venture "Extended Edition"', null, '4900.00'],
            [1999, 'Chevy', 'Venture "Extended Edition, Very Large"', null, '5000.00'],
            [1996, 'Jeep', 'Grand Cherokee', 'MUST SELL!
            air, moon roof, loaded', '4799.00'],
        ];

        $csv = Writer::fromString();
        $csv->setDelimiter('|');
        $csv->setQuoting(Quoting::All);
        $csv->insertAll($records);

        $expected = <<<CSV
"Year"|"Make"|"Model"|"Description"|"Price"
"1997"|"Ford"|"E350"|"ac,abs,moon"|"3000.00"
"1999"|"Chevy"|"Venture ""Extended Edition"""|""|"4900.00"
"1999"|"Chevy"|"Venture ""Extended Edition, Very Large"""|""|"5000.00"
"1996"|"Jeep"|"Grand Cherokee"|"MUST SELL!
            air, moon roof, loaded"|"4799.00"
CSV;

        self::assertSame(Quoting::All, $csv->getQuoting());
        self::assertStringContainsString($expected, $csv->toString());
    }

    public function testEncloseNothing(): void
    {
        /**
         * @see https://en.wikipedia.org/wiki/Comma-separated_values#Example
         */
        $records = [
            ['Year', 'Make', 'Model', 'Description', 'Price'],
            [1997, 'Ford', 'E350', 'ac,abs,moon', '3000.00'],
            [1999, 'Chevy', 'Venture "Extended Edition"', null, '4900.00'],
            [1999, 'Chevy', 'Venture "Extended Edition, Very Large"', null, '5000.00'],
            [1996, 'Jeep', 'Grand Cherokee', 'MUST SELL!
            air, moon roof, loaded', '4799.00'],
        ];

        $csv = Writer::fromString();
        $csv->setDelimiter('|');
        $csv->setQuoting(Quoting::None);
        $csv->insertAll($records);

        $expected = <<<CSV
Year|Make|Model|Description|Price
1997|Ford|E350|ac,abs,moon|3000.00
1999|Chevy|Venture "Extended Edition"||4900.00
1999|Chevy|Venture "Extended Edition, Very Large"||5000.00
1996|Jeep|Grand Cherokee|MUST SELL!
            air, moon roof, loaded|4799.00
CSV;

        self::assertSame(Quoting::None, $csv->getQuoting());
        self::assertStringContainsString($expected, $csv->toString());
    }

    public function test_escape_only_uses_the_current_controls_for_each_record(): void
    {
        $writer = Writer::fromString()->setDelimiter('|')->setEscape('\\')->setQuoting(Quoting::EscapeOnly);
        $writer->insertOne(['name' => 'a|b', 'amount' => 42, 'note' => null]);
        $writer->setDelimiter(';')->setEscape('!')->insertOne(['a|b;c!', "x\r\ny"]);

        self::assertSame("a\\|b|42|\na|b!;c!!;x!r!ny\n", $writer->toString());
    }

    public function testEscapeOnly(): void
    {
        /**
         * @see https://en.wikipedia.org/wiki/Comma-separated_values#Example
         */
        $records = [
            ['Year', 'Make', 'Model', 'Description', 'Price'],
            [1997, 'Ford', 'E350', 'ac,abs,moon', '3000.00'],
            [1999, 'Chevy', 'Venture "Extended Edition"', null, '4900.00'],
            [1999, 'Chevy', 'Venture "Extended Edition, Very Large"', null, '5000.00'],
            [1996, 'Jeep', 'Grand Cherokee', "MUST SELL!\nair, moon roof, loaded", '4799.00'],
        ];

        $csv = Writer::fromString();
        $csv->setDelimiter('|');
        $csv->setEscape('\\');
        $csv->setQuoting(Quoting::EscapeOnly);
        $csv->insertAll($records);

        $expected = <<<'CSV'
Year|Make|Model|Description|Price
1997|Ford|E350|ac,abs,moon|3000.00
1999|Chevy|Venture "Extended Edition"||4900.00
1999|Chevy|Venture "Extended Edition, Very Large"||5000.00
1996|Jeep|Grand Cherokee|MUST SELL!\nair, moon roof, loaded|4799.00
CSV;

        self::assertSame(Quoting::EscapeOnly, $csv->getQuoting());
        self::assertStringContainsString($expected, $csv->toString());
    }

    public function test_escape_only_escapes_the_escape_character(): void
    {
        $csv = Writer::fromString();
        $csv->setQuoting(Quoting::EscapeOnly);
        $csv->insertOne(['foo\\bar']);

        self::assertSame("foo\\\\bar\n", $csv->toString());
    }

    public function test_escape_only_escapes_the_delimiter_once(): void
    {
        $csv = Writer::fromString();
        $csv->setDelimiter('|');
        $csv->setQuoting(Quoting::EscapeOnly);
        $csv->insertOne(['foo|bar', 'foo\\|bar', "foo\r\nbar"]);

        self::assertSame("foo\\|bar|foo\\\\\\|bar|foo\\r\\nbar\n", $csv->toString());
    }

    public function test_quoting_escape_only_requires_a_non_empty_escape_character(): void
    {
        $this->expectException(InvalidArgument::class);
        $this->expectExceptionMessage('League\Csv\Quoting::EscapeOnly cannot be used with an empty escape character.');

        Writer::fromString()
            ->setQuoting(Quoting::EscapeOnly)
            ->setEscape('');
    }

    public function test_quoting_escape_only_requires_a_non_empty_escape_character_regardless_of_setter_order(): void
    {
        $this->expectException(InvalidArgument::class);
        $this->expectExceptionMessage('League\Csv\Quoting::EscapeOnly cannot be used with an empty escape character.');

        Writer::fromString()
            ->setEscape('')
            ->setQuoting(Quoting::EscapeOnly);
    }

    public function test_quoting_non_numeric_rejects_the_use_of_the_dot_character_as_delimiter(): void
    {
        $this->expectException(InvalidArgument::class);
        $this->expectExceptionMessage('League\Csv\Quoting::NonNumeric cannot be used with "." as delimiter or enclosure.');

        Writer::fromString()
            ->setDelimiter('.')
            ->setQuoting(Quoting::NonNumeric);
    }

    public function test_quoting_non_numeric_rejects_the_use_of_the_dot_character_as_enclosure(): void
    {
        $this->expectException(InvalidArgument::class);
        $this->expectExceptionMessage('League\Csv\Quoting::NonNumeric cannot be used with "." as delimiter or enclosure.');

        Writer::fromString()
            ->setQuoting(Quoting::NonNumeric)
            ->setEnclosure('.');
    }

    public function test_quoting_non_numeric_rejects_the_use_of_the_dot_character_as_delimiter_regardless_of_setter_order(): void
    {
        $this->expectException(InvalidArgument::class);
        $this->expectExceptionMessage('League\Csv\Quoting::NonNumeric cannot be used with "." as delimiter or enclosure.');

        Writer::fromString()
            ->setQuoting(Quoting::NonNumeric)
            ->setDelimiter('.');
    }

    public function test_failed_set_quoting_preserves_previous_quoting(): void
    {
        $writer = Writer::fromString()->setEscape('');

        try {
            $writer->setQuoting(Quoting::EscapeOnly);
            self::fail('Expected InvalidArgument to be thrown.');
        } catch (InvalidArgument) {
        }

        self::assertSame(Quoting::Minimal, $writer->getQuoting());

        $writer->insertOne(['a,b', "c\nd"]);
        self::assertSame("\"a,b\",\"c\nd\"\n", $writer->toString());

        $this->expectException(InvalidArgument::class);
        $writer->setQuoting(Quoting::EscapeOnly);
    }

    public function test_failed_set_quoting_non_numeric_preserves_previous_quoting(): void
    {
        $writerWithDotDelimiter = Writer::fromString()->setDelimiter('.');

        try {
            $writerWithDotDelimiter->setQuoting(Quoting::NonNumeric);
            self::fail('Expected InvalidArgument to be thrown.');
        } catch (InvalidArgument) {
        }

        self::assertSame(Quoting::Minimal, $writerWithDotDelimiter->getQuoting());

        $writerWithDotEnclosure = Writer::fromString()->setEnclosure('.');

        try {
            $writerWithDotEnclosure->setQuoting(Quoting::NonNumeric);
            self::fail('Expected InvalidArgument to be thrown.');
        } catch (InvalidArgument) {
        }

        self::assertSame(Quoting::Minimal, $writerWithDotEnclosure->getQuoting());

        $this->expectException(InvalidArgument::class);
        $writerWithDotEnclosure->setQuoting(Quoting::NonNumeric);
    }

    public function test_failed_set_escape_preserves_previous_escape(): void
    {
        $writer = Writer::fromString()->setQuoting(Quoting::EscapeOnly);

        try {
            $writer->setEscape('');
            self::fail('Expected InvalidArgument to be thrown.');
        } catch (InvalidArgument) {
        }

        self::assertSame('\\', $writer->getEscape());

        $writer->insertOne(['a,b', "c\nd"]);
        self::assertSame("a\\,b,c\\nd\n", $writer->toString());

        $this->expectException(InvalidArgument::class);
        $writer->setEscape('');
    }

    public function test_failed_set_delimiter_preserves_previous_delimiter(): void
    {
        $writer = Writer::fromString()->setQuoting(Quoting::NonNumeric);

        try {
            $writer->setDelimiter('.');
            self::fail('Expected InvalidArgument to be thrown.');
        } catch (InvalidArgument) {
        }

        self::assertSame(',', $writer->getDelimiter());

        $writer->insertOne([1.5, 'foo']);
        self::assertSame("1.5,\"foo\"\n", $writer->toString());

        $this->expectException(InvalidArgument::class);
        $writer->setDelimiter('.');
    }

    public function test_failed_set_enclosure_preserves_previous_enclosure(): void
    {
        $writer = Writer::fromString()->setQuoting(Quoting::NonNumeric);

        try {
            $writer->setEnclosure('.');
            self::fail('Expected InvalidArgument to be thrown.');
        } catch (InvalidArgument) {
        }

        self::assertSame('"', $writer->getEnclosure());

        $writer->insertOne([1.5, 'foo']);
        self::assertSame("1.5,\"foo\"\n", $writer->toString());

        $this->expectException(InvalidArgument::class);
        $writer->setEnclosure('.');
    }
}
