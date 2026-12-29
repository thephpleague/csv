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

use PhpBench\Attributes as Bench;
use SplFileObject;

use function assert;
use function dirname;
use function is_string;

final class BufferBench
{
    public function benchFetchColumnByName(): void
    {
        $reader = Reader::from(dirname(__DIR__).'/test_files/prenoms.csv')
            ->setDelimiter(';')
            ->setEscape('')
            ->setHeaderOffset(0);

        $total = 0;
        foreach (Buffer::from($reader)->fetchColumn('nombre') as $count) {
            assert(is_string($count));
            $total += (int) $count;
        }

        assert(279991 === $total);
    }

    public function benchSampleRecords(): void
    {
        $buffer = Buffer::from(Reader::fromPath(dirname(__DIR__).'/test_files/prenoms.csv')->setDelimiter(';')->setEscape(''));
        $count = 0;
        for ($i = 0; $i < 500; ++$i) {
            if ([] !== $buffer->nth(($i * 7919) % 10000)) {
                ++$count;
            }
        }

        assert(500 === $count);
    }

    #[Bench\OutputTimeUnit('seconds')]
    #[Bench\Assert('mode(variant.mem.peak) < 4700000'), Bench\Assert('mode(variant.time.avg) < 10000000')]
    public function benchLoadingRecordsUsingFromSplFileObject(): void
    {
        $path = dirname(__DIR__).'/test_files/prenoms.csv';

        Buffer::from(Reader::from(new SplFileObject($path)));
    }

    public function benchUpdateAndDeleteRecords(): void
    {
        $reader = Reader::fromPath(dirname(__DIR__).'/test_files/prenoms.csv')
            ->setDelimiter(';')
            ->setEscape('')
            ->setHeaderOffset(0);
        $buffer = Buffer::from($reader);
        $deleted = $buffer->delete(fn (array $row): bool => '2004' === $row['annee']);
        $updated = $buffer->update(fn (array $row): bool => '2006' === $row['annee'], ['annee' => '2005']);

        assert(1022 === $deleted);
        assert(1078 === $updated);
    }

    #[Bench\OutputTimeUnit('seconds')]
    #[Bench\Assert('mode(variant.mem.peak) < 4700000'), Bench\Assert('mode(variant.time.avg) < 10000000')]
    public function benchLoadingRecordsUsingFromStreamResource(): void
    {
        $path = dirname(__DIR__).'/test_files/prenoms.csv';

        Buffer::from(Reader::from($path));
    }

    public function benchInsertAssociativeRecords(): void
    {
        $reader = Reader::from(dirname(__DIR__).'/test_files/prenoms.csv')
            ->setDelimiter(';')
            ->setEscape('')
            ->setHeaderOffset(0);
        $buffer = new Buffer(array_values($reader->getHeader()));
        foreach ($reader as $record) {
            $buffer->insert($record);
        }

        assert(10121 === $buffer->recordCount());
    }

    #[Bench\OutputTimeUnit('seconds')]
    #[Bench\Assert('mode(variant.mem.peak) < 40000000'), Bench\Assert('mode(variant.time.avg) < 10000000')]
    public function benchWritingAndDeletingEntries(): void
    {
        $numRows = 10_000;
        $buffer = new Buffer(header: ['foo', 'bar', 'baz']);
        for ($i = 1; $i <= $numRows; ++$i) {
            $buffer->insert(
                ["csv--{$i}1", "csv--{$i}2", "csv--{$i}3"],
                ["csv--{$i}1", "csv--{$i}2", "csv--{$i}3"],
                ["csv--{$i}1", "csv--{$i}2", "csv--{$i}3"],
                ["csv--{$i}1", "csv--{$i}2", "csv--{$i}3"],
                ["csv--{$i}1", "csv--{$i}2", "csv--{$i}3"],
                ["csv--{$i}1", "csv--{$i}2", "csv--{$i}3"],
                ["csv--{$i}1", "csv--{$i}2", "csv--{$i}3"],
                ["csv--{$i}1", "csv--{$i}2", "csv--{$i}3"],
                ["csv--{$i}1", "csv--{$i}2", "csv--{$i}3"],
                ["csv--{$i}1", "csv--{$i}2", "csv--{$i}3"],
            );
        }

        $buffer->delete(fn (array $row, int $offset): bool => ($offset % 2) === 0);
        assert(50_000 === $buffer->recordCount());
    }

    public function benchReadWithCustomHeader(): void
    {
        $reader = Reader::from(dirname(__DIR__).'/test_files/prenoms.csv')
            ->setDelimiter(';')
            ->setEscape('')
            ->setHeaderOffset(0);
        $records = Buffer::from($reader)->getRecords([1 => 'count', 0 => 'name']);
        $total = 0;
        foreach ($records as $record) {
            assert(is_string($record['count']));
            $total += (int) $record['count'];
        }

        assert(279991 === $total);
    }
}
