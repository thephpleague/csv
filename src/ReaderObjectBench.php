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

final class ReaderObjectBench
{
    private function reader(): Reader
    {
        return Reader::from(dirname(__DIR__).'/test_files/prenoms.csv')
            ->setDelimiter(';')
            ->setEscape('')
            ->setHeaderOffset(0);
    }

    public function benchGetRecordsAsObjectWithStrings(): void
    {
        $class = new class () {
            public string $prenoms;
            public string $nombre;
            public string $sexe;
            public string $annee;
        };

        $total = 0;
        foreach ($this->reader()->getRecordsAsObject($class::class) as $record) {
            $total += (int) $record->nombre;
        }

        assert(279991 === $total);
    }

    public function benchGetRecordsAsObjectWithIntegers(): void
    {
        $class = new class () {
            public string $prenoms;
            public int $nombre;
            public string $sexe;
            public int $annee;
        };

        $total = 0;
        foreach ($this->reader()->getRecordsAsObject($class::class) as $record) {
            $total += $record->nombre;
        }

        assert(279991 === $total);
    }
}
