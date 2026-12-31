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

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use TypeError;

use function fputcsv;
use function fwrite;
use function tmpfile;

#[Group('csv')]
final class InfoTest extends TestCase
{
    public function testDetectDelimiterListWithInvalidRowLimit(): void
    {
        $file = tmpfile();
        fwrite($file, "How are you today ?\nI'm doing fine thanks!");
        $csv = Reader::from($file);

        $this->expectException(Exception::class);

        Info::getDelimiterStats($csv, [','], -4); /* @phpstan-ignore-line */
    }

    public function testDetectDelimiterListWithInvalidDelimiter(): void
    {
        $this->expectException(TypeError::class);

        $file = tmpfile();
        fwrite($file, "How are you today ?\nI'm doing fine thanks!");
        $csv = Reader::from($file);

        Info::getDelimiterStats($csv, [',', []]); /* @phpstan-ignore-line */
    }

    public function testDetectDelimiterListWithNoCSV(): void
    {
        $file = tmpfile();
        fwrite($file, "How are you today ?\nI'm doing fine thanks!");
        $csv = Reader::from($file);

        self::assertSame(['toto' => 0, '|' => 0], Info::getDelimiterStats($csv, ['toto', '|'], 5));
    }

    public function testDetectDelimiterWithNoValidDelimiter(): void
    {
        $file = tmpfile();
        fwrite($file, "How are you today ?\nI'm doing fine thanks!");
        $csv = Reader::from($file);

        self::assertSame(['toto' => 0], Info::getDelimiterStats($csv, ['toto'], 5));
    }

    public function testDelimiterStatsPreserveNumericDelimiterKeys(): void
    {
        self::assertSame(
            [7 => 3, ',' => 0],
            Info::getDelimiterStats(Reader::fromString('a7b'), ['7', ','])
        );
    }

    public function testDetectDelimiterListWithInconsistentCSV(): void
    {
        $data = tmpfile();
        fputcsv($data, ['toto', 'tata', 'tutu'], separator: ';', escape: '\\');
        fputcsv($data, ['toto', 'tata', 'tutu'], separator: '|', escape: '\\');
        fputcsv($data, ['toto', 'tata', 'tutu'], separator: '|', escape: '\\');
        fputcsv($data, ['toto', 'tata', 'tutu'], separator: '|', escape: '\\');

        self::assertSame(
            ['|' => 12, ';' => 4],
            Info::getDelimiterStats(Reader::from($data), ['|', ';'], 5)
        );
    }

    public function testDelimiterStatsRestoreReaderSettingsWhenFormattingFails(): void
    {
        $csv = Reader::fromString("a;b\n1;2")->setDelimiter(';')->setHeaderOffset(0);
        $csv->addFormatter(static fn (array $record): array => throw new RuntimeException('Formatting failed'));

        $this->expectException(RuntimeException::class);

        try {
            Info::getDelimiterStats($csv, [',']);
        } finally {
            self::assertSame(';', $csv->getDelimiter());
            self::assertSame(0, $csv->getHeaderOffset());
        }
    }

    public function testDetectDelimiterKeepOriginalDelimiter(): void
    {
        $file = tmpfile();
        fwrite($file, "How are you today ?\nI'm doing fine thanks!");
        $csv = Reader::from($file);
        $csv->setDelimiter('@');

        Info::getDelimiterStats($csv, ['toto', '|'], 5);

        self::assertSame('@', $csv->getDelimiter());
    }

    public function testExpectedLimitIsUsedIssue366(): void
    {
        $text = <<<EOF
foo;bar;hello_world
42;1,2,3,4,5;true
EOF;
        $expected = [';' => 4, ',' => 0];
        $reader = Reader::fromString($text);

        self::assertSame($expected, Info::getDelimiterStats($reader, [';', ','], 1));
    }
}
