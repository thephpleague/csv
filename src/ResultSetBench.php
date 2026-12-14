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

final class ResultSetBench
{
    private function reader(): Reader
    {
        return Reader::from(dirname(__DIR__).'/test_files/prenoms.csv')
            ->setDelimiter(';')
            ->setEscape('')
            ->setHeaderOffset(0);
    }

    public function benchFetchColumn(): void
    {
        $total = 0;
        foreach ($this->reader()->fetchColumn('nombre') as $count) {
            assert(is_string($count));
            $total += (int) $count;
        }

        assert(279991 === $total);
    }

    public function benchFetchPairs(): void
    {
        $total = 0;
        foreach ($this->reader()->fetchPairs('prenoms', 'nombre') as $count) {
            assert(is_string($count));
            $total += (int) $count;
        }

        assert(279991 === $total);
    }
}
