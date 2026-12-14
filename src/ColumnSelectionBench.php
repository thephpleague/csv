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

final class ColumnSelectionBench
{
    private function reader(): Reader
    {
        return Reader::from(dirname(__DIR__).'/test_files/prenoms.csv')
            ->setDelimiter(';')
            ->setEscape('')
            ->setHeaderOffset(0);
    }

    public function benchSelect(): void
    {
        $this->sumCounts($this->reader()->select('nombre', 'prenoms'));
    }

    public function benchSelectAllExcept(): void
    {
        $this->sumCounts($this->reader()->selectAllExcept('sexe', 'annee'));
    }

    private function sumCounts(TabularDataReader $records): void
    {
        $total = 0;
        foreach ($records as $record) {
            assert(is_string($record['nombre']));
            $total += (int) $record['nombre'];
        }

        assert(279991 === $total);
    }
}
