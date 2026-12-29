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
use OutOfRangeException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

use function explode;
use function fclose;
use function fflush;
use function fopen;
use function fwrite;
use function implode;
use function intdiv;
use function mb_convert_encoding;
use function rewind;
use function str_pad;
use function str_repeat;
use function str_starts_with;
use function stream_filter_register;
use function stream_get_contents;
use function stream_get_filters;
use function strtoupper;
use function substr;
use function tmpfile;

#[Group('converter')]
#[Group('filter')]
final class CharsetConverterTest extends TestCase
{
    public function testCharsetConverterTriggersException(): void
    {
        $this->expectException(OutOfRangeException::class);
        (new CharsetConverter())->inputEncoding('');
    }

    public function testCharsetConverterRemainsTheSame(): void
    {
        $converter = new CharsetConverter();
        self::assertSame($converter, $converter->inputEncoding('utf-8'));
        self::assertSame($converter, $converter->outputEncoding('UtF-8'));
        self::assertNotEquals($converter->outputEncoding('iso-8859-15'), $converter);
    }

    public function testCharsetConverterDoesNothing(): void
    {
        $converter = new CharsetConverter();
        $expected = new ArrayIterator([['a' => 'bé']]);
        /** @var array<string> $record */
        $record = $expected[0];
        self::assertEquals($expected, $converter->convert($expected));
        self::assertEquals($record, ($converter)($record));
        self::assertNotEquals($record, ($converter->outputEncoding('utf-16'))($record));
    }

    public function testCharsetConverterConvertsAnArray(): void
    {
        $expected = ['Batman', 'Superman', 'Anaïs'];
        $raw = explode(',', (string) mb_convert_encoding(implode(',', $expected), 'iso-8859-15', 'utf-8'));
        $converter = (new CharsetConverter())
            ->inputEncoding('iso-8859-15')
            ->inputEncoding('iso-8859-15')
            ->outputEncoding('utf-8')
        ;

        self::assertSame($expected, [...$converter->convert([$raw])][0]);
    }

    public function testCharsetConverterConvertsAnIterator(): void
    {
        $expected = new ArrayIterator(['Batman', 'Superman', 'Anaïs']);
        $converter = (new CharsetConverter())
            ->inputEncoding('iso-8859-15')
            ->outputEncoding('utf-8')
        ;
        self::assertInstanceOf(Iterator::class, $converter->convert($expected));
    }

    public function testCharsetConverterAsStreamFilter(): void
    {
        $expected = 'Batman,Superman,Anaïs';
        $raw = (string) mb_convert_encoding($expected, 'iso-8859-15', 'utf-8');
        $csv = Reader::fromString($raw)
            ->appendStreamFilterOnRead('string.toupper');
        CharsetConverter::addTo($csv, 'iso-8859-15', 'utf-8');

        self::assertContains(CharsetConverter::FILTERNAME.'.*', stream_get_filters());
        self::assertSame(strtoupper($expected), $csv->toString());
    }

    public function testCharsetConverterAsStreamFilterFailed(): void
    {
        $this->expectException(InvalidArgument::class);
        stream_filter_register(CharsetConverter::FILTERNAME.'.*', CharsetConverter::class);
        $expected = 'Batman,Superman,Anaïs';
        $raw = (string) mb_convert_encoding($expected, 'iso-8859-15', 'utf-8');
        Reader::fromString($raw)
            ->appendStreamFilterOnRead('string.toupper')
            ->appendStreamFilterOnRead('convert.league.csv.iso-8859-15:utf-8')
        ;
    }

    public function testOnCreateFailsWithWrongFiltername(): void
    {
        $converter = new CharsetConverter();
        $converter->filtername = 'toto';
        self::assertFalse($converter->onCreate());
    }

    public function testOnCreateFailedWithWrongParams(): void
    {
        $converter = new CharsetConverter();
        $converter->filtername = CharsetConverter::FILTERNAME.'.foo/bar';
        self::assertFalse($converter->onCreate());
    }

    #[DataProvider('converterProvider')]
    public function testConvertOnlyStringField(array $record, array $expected): void
    {
        $converter = (new CharsetConverter())
            ->inputEncoding('iso-8859-15')
            ->outputEncoding('utf-8');

        self::assertSame($expected, [...$converter->convert([$record])][0]);
    }

    public static function converterProvider(): array
    {
        return [
            'only numeric values' => [
                'record' => [1, 2, 3],
                'expected' => [1, 2, 3],
            ],
            'only string values' => [
                'record' => ['1', '2', '3'],
                'expected' => ['1', '2', '3'],
            ],
            'mixed values' => [
                'record' => [1, '2', 3],
                'expected' => [1, '2', 3],
            ],
            'mixed offset' => [
                'record' => [1 => 1, '2' => '2', 3 => 3],
                'expected' => [1 => 1, '2' => '2', 3 => 3],
            ],
        ];
    }

    public function testItConvertsNumericStringsToAMultibyteEncoding(): void
    {
        $record = ['name' => 'a', '1.5' => '12', 'price' => '-3.5', 'total' => 3, 'note' => null];
        $utf16 = static fn (string $value): string => mb_convert_encoding($value, 'UTF-16LE', 'UTF-8');
        $expected = [
            $utf16('name') => $utf16('a'),
            $utf16('1.5') => $utf16('12'),
            $utf16('price') => $utf16('-3.5'),
            $utf16('total') => 3,
            $utf16('note') => null,
        ];

        $converter = (new CharsetConverter())->inputEncoding('UTF-8')->outputEncoding('UTF-16LE');

        self::assertSame($expected, $converter($record));
    }

    public function testItDoesNotChangeTheCSVContentIfNoBOMSequenceIsFound(): void
    {
        $data = <<<CSV
"start
end"
CSV;
        $reader = Reader::fromString($data);
        CharsetConverter::addBOMSkippingTo($reader);
        $reader->includeInputBOM();

        self::assertSame(
            [['start
end']],
            [...$reader]
        );
    }

    public function testItSkipsTheBOMSequenceOfAStreamResource(): void
    {
        $resource = fopen('php://temp', 'r+');
        self::assertIsResource($resource);
        fwrite($resource, "\xFF\xFEa\x00b\x00c\x00");
        rewind($resource);

        CharsetConverter::addBOMSkippingTo($resource);

        self::assertSame('abc', stream_get_contents($resource));

        fclose($resource);
    }

    #[DataProvider('providesBOMSequences')]
    public static function testItSkipBOMSequenceBeforeConsumingTheCSVStream(string $sequence): void
    {
        $data = <<<CSV
"start
end"
CSV;
        $reader = Reader::fromString($sequence.$data);
        $reader->includeInputBOM();
        CharsetConverter::addBOMSkippingTo($reader);

        self::assertSame(
            [['start
end']],
            [...$reader]
        );
    }

    #[DataProvider('providesBOMSequences')]
    public function testItOnlySkipOnceTheBOMSequenceBeforeConsumingTheCSVStreamOnMultipleLine(string $sequence): void
    {
        $data = <<<CSV
"{$sequence}start
end"
CSV;
        $reader = Reader::fromString($sequence.$data);
        $reader->includeInputBOM();
        CharsetConverter::addBOMSkippingTo($reader);

        self::assertSame(
            [[$sequence.'start
end']],
            [...$reader]
        );
    }

    #[DataProvider('providesBOMSequences')]
    public function testItOnlySkipOnceTheBOMSequenceBeforeConsumingTheCSVStreamOnSingleLine(string $sequence): void
    {
        $reader = Reader::fromString($sequence.$sequence.'start,'.$sequence.'end');
        CharsetConverter::addBOMSkippingTo($reader);
        $reader->includeInputBOM();

        self::assertSame([[$sequence.'start', $sequence.'end']], [...$reader]);
    }

    #[DataProvider('providesUnicodeEncodingsWithBOM')]
    public function testItKeepsTheByteOrderOfTheBOMAfterTheFirstChunk(string $encoding, Bom $bom): void
    {
        $csv = str_repeat("1,héllo wörld,日本語\n", 4);
        $reader = Reader::fromString($bom->value.mb_convert_encoding($csv, $bom->encoding(), 'UTF-8'));
        CharsetConverter::addTo($reader, $encoding, 'UTF-8');

        self::assertSame($csv, $reader->toString());
    }

    #[DataProvider('providesBOMWithAnExplicitByteOrder')]
    public function testItSkipsTheBOMConvertedWithAnExplicitByteOrder(Bom $bom): void
    {
        $csv = "\"name\",city\n1,Рим\n";
        $reader = Reader::fromString($bom->value.mb_convert_encoding($csv, $bom->encoding(), 'UTF-8'));
        CharsetConverter::addTo($reader, $bom->encoding(), 'UTF-8');
        $reader->setHeaderOffset(0);

        self::assertSame(['name', 'city'], $reader->getHeader());
        self::assertSame([['name' => '1', 'city' => 'Рим']], [...$reader]);
        self::assertSame($csv, $reader->toString());
    }

    public static function providesBOMWithAnExplicitByteOrder(): iterable
    {
        yield 'UTF-16LE' => ['bom' => Bom::Utf16Le];
        yield 'UTF-16BE' => ['bom' => Bom::Utf16Be];
        yield 'UTF-32LE' => ['bom' => Bom::Utf32Le];
        yield 'UTF-32BE' => ['bom' => Bom::Utf32Be];
    }

    public static function providesUnicodeEncodingsWithBOM(): iterable
    {
        yield 'UTF-16 little endian' => ['encoding' => 'UTF-16', 'bom' => Bom::Utf16Le];
        yield 'UTF-16 big endian' => ['encoding' => 'UTF-16', 'bom' => Bom::Utf16Be];
        yield 'UTF-32 little endian' => ['encoding' => 'UTF-32', 'bom' => Bom::Utf32Le];
        yield 'UTF-32 big endian' => ['encoding' => 'UTF-32', 'bom' => Bom::Utf32Be];
    }

    public static function providesBOMSequences(): iterable
    {
        yield 'BOM UTF-8' => [
            'sequence' => Bom::Utf8->value,
        ];
    }

    #[Test]
    public function it_will_return_an_empty_string_if_the_multibyte_string_is_invalid(): void
    {
        /** @var resource $file */
        $file = tmpfile();
        CharsetConverter::appendOnWriteTo($file);

        $dataStart = str_pad('', 128, 'joe');
        $dataEnd = substr('💩', 0, 2);

        fwrite($file, $dataStart.$dataEnd);
        fflush($file);
        rewind($file);
        $fileContents = stream_get_contents($file);

        self::assertNotSame($dataStart.$dataEnd, $fileContents);
        self::assertSame('', $fileContents);
    }

    #[Test]
    public function it_will_return_the_correct_cotent_if_the_strem_is_split_inside_a_multibyte_string(): void
    {
        /** @var resource $file */
        $file = tmpfile();
        CharsetConverter::appendOnReadTo($file);

        fwrite($file, '💩');
        fflush($file);

        rewind($file);
        self::assertSame(substr('💩', 0, 2), stream_get_contents($file, length: 2, offset: 0));
        self::assertSame(substr('💩', 2), stream_get_contents($file, offset: 2));

        rewind($file);
        self::assertSame('💩', stream_get_contents($file));
    }

    #[Test]
    public function it_only_skips_the_bom_at_the_start_of_the_stream(): void
    {
        // the second record starts the second chunk of 8192 bytes
        $padding = str_repeat('a', 8192 - 3 - 1);
        $reader = Reader::fromString(Bom::Utf8->value.$padding."\n".Bom::Utf8->value."b,c\n");
        $reader->includeInputBOM();
        CharsetConverter::addBOMSkippingTo($reader);

        self::assertSame([[$padding], [Bom::Utf8->value.'b', 'c']], [...$reader]);
    }

    #[Test]
    public function it_does_not_skip_bom_like_bytes_in_the_middle_of_the_stream(): void
    {
        $reader = Reader::fromString(str_repeat('a', 8191)."\n\xFF\xFEz\n");
        CharsetConverter::addTo($reader, 'ISO-8859-1', 'UTF-8', [CharsetConverter::BOM_SEQUENCE => CharsetConverter::SKIP_BOM_SEQUENCE]);

        self::assertSame(['ÿþz'], [...$reader][1]);
    }

    #[Test]
    public function it_does_not_skip_a_bom_of_another_encoding_in_the_middle_of_the_stream(): void
    {
        // U+BBEF U+00BF is encoded as EF BB BF 00 in UTF-16LE, which starts like the UTF-8 BOM
        $csv = str_repeat('a', 4096 - 1 - 1)."\n\u{BBEF}\u{00BF}b,c\n";
        $reader = Reader::fromString(Bom::Utf16Le->value.mb_convert_encoding($csv, 'UTF-16LE', 'UTF-8'));
        $reader->includeInputBOM();
        CharsetConverter::addBOMSkippingTo($reader);

        self::assertSame(["\u{BBEF}\u{00BF}b", 'c'], [...$reader][1]);
    }

    #[Test]
    #[DataProvider('providesUnicodeEncodingsWithBOM')]
    public function it_keeps_a_zero_width_no_break_space_found_at_the_start_of_a_later_chunk(string $encoding, Bom $bom): void
    {
        $unitLength = str_starts_with($bom->encoding(), 'UTF-16') ? 2 : 4;
        $padding = str_repeat('a', intdiv(8192, $unitLength) - 2);
        $csv = $padding."\n\u{FEFF}b,c\n";
        $reader = Reader::fromString($bom->value.mb_convert_encoding($csv, $bom->encoding(), 'UTF-8'));
        $reader->includeInputBOM();
        CharsetConverter::addTo($reader, $encoding, 'UTF-8');

        self::assertSame([[$padding], ["\u{FEFF}b", 'c']], [...$reader]);
    }

    #[Test]
    public function it_only_reads_the_bom_from_the_first_write(): void
    {
        /** @var resource $file */
        $file = tmpfile();
        CharsetConverter::appendOnReadTo($file, 'UTF-16', 'UTF-8');

        fwrite($file, Bom::Utf16Be->value.mb_convert_encoding("a\n", 'UTF-16BE', 'UTF-8'));
        fwrite($file, (string) mb_convert_encoding("\u{FEFF}b\n", 'UTF-16BE', 'UTF-8'));
        fflush($file);
        rewind($file);

        self::assertSame("a\n\u{FEFF}b\n", stream_get_contents($file));
    }

    #[Test]
    public function it_only_reads_the_bom_from_the_start_of_the_stream_during_a_read_larger_than_a_chunk(): void
    {
        $csv = str_repeat('a', 4096 - 1 - 1)."\n\u{FEFF}b\n";

        /** @var resource $file */
        $file = tmpfile();
        fwrite($file, Bom::Utf16Le->value.mb_convert_encoding($csv, 'UTF-16LE', 'UTF-8'));
        fflush($file);
        CharsetConverter::appendOnReadTo($file, 'UTF-16', 'UTF-8');

        rewind($file);
        self::assertSame($csv, stream_get_contents($file));

        rewind($file);
        self::assertSame($csv, stream_get_contents($file));
    }

    public function test_it_does_not_skip_the_bom_when_writing(): void
    {
        $content = 'hello world';
        $input = Bom::Utf16Le->value.mb_convert_encoding($content, 'UTF-16LE', 'UTF-8');
        $stream = fopen('php://temp', 'w+b');
        self::assertIsResource($stream);

        CharsetConverter::appendOnWriteTo($stream, 'UTF-16LE');

        fwrite($stream, $input);
        fflush($stream);
        rewind($stream);

        self::assertSame("\u{FEFF}".$content, stream_get_contents($stream));

        fclose($stream);
    }
}
