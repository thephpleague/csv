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

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

use function fclose;
use function fgetcsv;
use function fread;
use function fwrite;
use function implode;
use function rewind;
use function str_repeat;
use function stream_get_contents;
use function stream_set_chunk_size;
use function substr;
use function tmpfile;

final class SwapDelimiterTest extends TestCase
{
    #[Test]
    public function it_can_swap_the_delimiter_on_read(): void
    {
        $document = <<<CSV
observedOn💩temperature💩place
2023-10-01💩18💩Yamoussokro
2023-10-02💩21💩Yamoussokro
2023-10-03💩15💩Yamoussokro
2023-10-01💩22💩Abidjan
2023-10-02💩19💩Abidjan
2023-10-03💩💩Abidjan
CSV;

        $reader = Reader::fromString($document);
        $reader->setDelimiter("\x02");
        SwapDelimiter::addTo($reader, '💩');
        $reader->setHeaderOffset(0);

        self::assertSame(
            ['observedOn' => '2023-10-01', 'temperature' => '18', 'place' => 'Yamoussokro'],
            $reader->first()
        );
    }

    #[Test]
    public function it_can_swap_the_delimiter_on_write(): void
    {
        $writer = Writer::fromString();
        $writer->setDelimiter("\x02");
        SwapDelimiter::addTo($writer, '💩');

        $writer->insertOne(['observeedOn' => '2023-10-01', 'temperature' => '18', 'place' => 'Yamoussokro']);
        self::assertSame('2023-10-01💩18💩Yamoussokro'."\n", $writer->toString());
    }

    #[Test]
    public function it_does_not_swap_the_delimiter_inside_an_enclosed_field_on_read(): void
    {
        $reader = Reader::fromString("name||note\nAnn||\"yes||no\"\n");
        $reader->setDelimiter("\x02");
        SwapDelimiter::addTo($reader, '||');
        $reader->setHeaderOffset(0);

        self::assertSame(['name' => 'Ann', 'note' => 'yes||no'], $reader->first());
    }

    #[Test]
    #[DataProvider('provideBoms')]
    public function it_handles_every_bom_on_read(Bom $bom): void
    {
        $reader = Reader::fromString($bom->value."\"yes||no\"||Ann\n");
        $reader->setDelimiter("\x02");
        SwapDelimiter::addTo($reader, '||');

        self::assertSame(['yes||no', 'Ann'], $reader->nth(0));

        // the BOM may also be split between chunks
        $stream = tmpfile();
        self::assertIsResource($stream);
        fwrite($stream, $bom->value."\"yes||no\"||Ann\n");
        rewind($stream);
        stream_set_chunk_size($stream, 1);
        $reader = Reader::from($stream);
        $reader->setDelimiter("\x02");
        SwapDelimiter::addTo($reader, '||');

        self::assertSame(['yes||no', 'Ann'], $reader->nth(0));
        fclose($stream);
    }

    /**
     * @return iterable<string, array{bom: Bom}>
     */
    public static function provideBoms(): iterable
    {
        foreach (Bom::cases() as $bom) {
            yield $bom->name => ['bom' => $bom];
        }
    }

    #[Test]
    public function it_encloses_a_field_containing_the_delimiter_on_write(): void
    {
        $writer = Writer::fromString();
        $writer->setDelimiter("\x02");
        SwapDelimiter::addTo($writer, '||');

        $writer->insertOne(['Ann', 'yes||no']);
        self::assertSame('Ann||"yes||no"'."\n", $writer->toString());
    }

    #[Test]
    public function it_does_not_swap_the_separator_inside_an_enclosed_field_on_write(): void
    {
        $writer = Writer::fromString();
        $writer->setDelimiter("\x02");
        SwapDelimiter::addTo($writer, '||');

        $writer->insertOne(['Ann', "yes\x02no"]);
        self::assertSame('Ann||"yes'."\x02".'no"'."\n", $writer->toString());
    }

    #[Test]
    #[DataProvider('provideDelimitersWithWhitespace')]
    public function it_keeps_the_whitespace_of_the_delimiters(string $inputDelimiter, string $delimiter): void
    {
        $record = ['a', 'b c', 'd'];
        $document = implode($inputDelimiter, $record)."\n";

        $reader = Reader::fromString($document);
        $reader->setDelimiter($delimiter);
        SwapDelimiter::addTo($reader, $inputDelimiter);

        self::assertSame($record, $reader->nth(0));

        $writer = Writer::fromString();
        $writer->setDelimiter($delimiter);
        SwapDelimiter::addTo($writer, $inputDelimiter);
        $writer->insertOne(['a', 'bc', 'd']);

        self::assertSame(implode($inputDelimiter, ['a', 'bc', 'd'])."\n", $writer->toString());
    }

    /**
     * @return iterable<string, array{inputDelimiter: string, delimiter: string}>
     */
    public static function provideDelimitersWithWhitespace(): iterable
    {
        yield 'a tab as the CSV delimiter' => ['inputDelimiter' => '||', 'delimiter' => "\t"];
        yield 'an input delimiter made of tabs' => ['inputDelimiter' => "\t\t", 'delimiter' => ','];
        yield 'an input delimiter surrounded by spaces' => ['inputDelimiter' => ' | ', 'delimiter' => "\x02"];
        yield 'an input delimiter ending with a space' => ['inputDelimiter' => '; ', 'delimiter' => "\x02"];
    }

    #[Test]
    public function it_prepends_the_filter_before_existing_filters(): void
    {
        $stream = fopen('php://temp', 'w+');
        self::assertIsResource($stream);
        stream_filter_append($stream, 'string.rot13', STREAM_FILTER_WRITE);
        SwapDelimiter::prependTo($stream, 'a', ',');
        fwrite($stream, "x,y\n");
        rewind($stream);
        $contents = stream_get_contents($stream);
        fclose($stream);

        self::assertSame("knl\n", $contents);
    }

    #[Test]
    public function it_appends_the_filter_after_existing_filters(): void
    {
        $stream = fopen('php://temp', 'w+');
        self::assertIsResource($stream);
        stream_filter_append($stream, 'string.rot13', STREAM_FILTER_WRITE);
        SwapDelimiter::appendTo($stream, 'a', ',');
        fwrite($stream, "x,y\n");
        rewind($stream);
        $contents = stream_get_contents($stream);
        fclose($stream);

        self::assertSame("kal\n", $contents);
    }

    #[Test]
    public function it_can_swap_the_delimiter_on_read_with_stream_and_small_chunk_size(): void
    {
        $document = <<<CSV
observedOn💩temperature💩place
2023-10-01💩18💩Yamoussokro
2023-10-02💩21💩Yamoussokro
2023-10-03💩15💩Yamoussokro
2023-10-01💩22💩Abidjan
2023-10-02💩19💩Abidjan
2023-10-03💩💩Abidjan
CSV;
        $stream = tmpfile();
        stream_set_chunk_size($stream, 1);
        self::assertIsResource($stream);
        fwrite($stream, $document);
        rewind($stream);
        SwapDelimiter::appendTo($stream, '💩', ',');

        $records = [];
        while (($fields = fgetcsv($stream, escape: '')) !== false) {
            $records[] = $fields;
        }

        self::assertCount(7, $records);
        self::assertSame(['observedOn', 'temperature', 'place'], $records[0]);
    }

    #[Test]
    #[DataProvider('providesDelimiterSplitPositions')]
    public function it_does_not_prepend_a_split_delimiter_to_the_stream_once_rewound(int $bytesInFirstChunk): void
    {
        // the delimiter is split between the first two chunks of 8192 bytes
        $padding = str_repeat('a', 8192 - $bytesInFirstChunk);
        $reader = Reader::fromString($padding."💩b\nc💩d\n");
        SwapDelimiter::addTo($reader, '💩');

        self::assertSame([$padding, 'b'], $reader->first());
        self::assertSame([[$padding, 'b'], ['c', 'd']], [...$reader]);
    }

    #[Test]
    #[DataProvider('providesDelimiterSplitPositions')]
    public function it_swaps_a_split_delimiter_once_the_stream_is_rewound(int $bytesInFirstChunk): void
    {
        $padding = str_repeat('a', 8192 - $bytesInFirstChunk);

        /** @var resource $stream */
        $stream = tmpfile();
        fwrite($stream, $padding."💩b\n");
        rewind($stream);
        SwapDelimiter::appendTo($stream, '💩', ',');

        self::assertSame(substr($padding, 0, 10), fread($stream, 10));
        rewind($stream);
        self::assertSame($padding.",b\n", stream_get_contents($stream));
        fclose($stream);
    }

    /**
     * @return iterable<string, array{bytesInFirstChunk: int}>
     */
    public static function providesDelimiterSplitPositions(): iterable
    {
        yield 'split 1+3' => ['bytesInFirstChunk' => 1];
        yield 'split 2+2' => ['bytesInFirstChunk' => 2];
        yield 'split 3+1' => ['bytesInFirstChunk' => 3];
    }
}
