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

use function assert;
use function is_string;

final class ReaderCallbackBench
{
    private function reader(): Reader
    {
        return Reader::from(dirname(__DIR__).'/test_files/prenoms.csv')
            ->setDelimiter(';')
            ->setEscape('')
            ->setHeaderOffset(0);
    }

    public function benchEach(): void
    {
        $total = 0;
        $this->reader()->each(static function (array $row) use (&$total): void {
            assert(is_string($row['nombre']));
            $total += (int) $row['nombre'];
        });

        assert(279991 === $total);
    }

    public function benchReduce(): void
    {
        $total = $this->reader()->reduce(static function (?int $sum, array $row): int {
            assert(is_string($row['nombre']));

            return ($sum ?? 0) + (int) $row['nombre'];
        }, 0);

        assert(279991 === $total);
    }

    public function benchExistsWithoutMatch(): void
    {
        $found = $this->reader()->exists(static fn (array $row): bool => '-1' === $row['nombre']);

        assert(!$found);
    }
}
