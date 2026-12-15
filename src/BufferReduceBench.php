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

use PhpBench\Attributes\BeforeMethods;

use function assert;
use function dirname;
use function is_string;

final class BufferReduceBench
{
    private Buffer $buffer;

    public function loadBuffer(): void
    {
        $reader = Reader::fromPath(dirname(__DIR__).'/test_files/prenoms.csv')
            ->setDelimiter(';')
            ->setEscape('')
            ->setHeaderOffset(0);
        $this->buffer = Buffer::from($reader);
    }

    #[BeforeMethods(['loadBuffer'])]
    public function benchReduce(): void
    {
        $total = $this->buffer->reduce(static function (?int $sum, array $row): int {
            assert(is_string($row['nombre']));

            return ($sum ?? 0) + (int) $row['nombre'];
        }, 0);

        assert(279991 === $total);
    }
}
