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
use function iterator_count;
use function str_repeat;

final class StatementBench
{
    private function reader(): Reader
    {
        return Reader::from(dirname(__DIR__).'/test_files/prenoms.csv')
            ->setDelimiter(';')
            ->setEscape('')
            ->setHeaderOffset(0);
    }

    public function benchOrderBySingleColumn(): void
    {
        $statement = (new Statement())->orderByDesc('nombre');
        $count = iterator_count($statement->process($this->reader()));

        assert(10121 === $count);
    }

    public function benchOrderByYearAndCount(): void
    {
        $statement = (new Statement())->orderByAsc('annee')->orderByDesc('nombre');
        $count = iterator_count($statement->process($this->reader()));

        assert(10121 === $count);
    }

    public function benchFilterByMultipleColumns(): void
    {
        $statement = (new Statement())
            ->andWhere('annee', '>=', '2006')
            ->andWhere('nombre', '>=', 5)
            ->andWhere('sexe', '=', 'F')
            ->andWhere('annee', '<=', '2010');
        $count = iterator_count($statement->process($this->reader()));

        assert(2784 === $count);
    }

    public function benchFilterByYear(): void
    {
        $statement = (new Statement())->andWhere('annee', '=', '2004');
        $count = iterator_count($statement->process($this->reader()));

        assert(1022 === $count);
    }

    public function benchCompareStockToMinimum(): void
    {
        $reader = Reader::fromString("stock,min\n".str_repeat("4,10\n12,8\n10,10\n", 5000))
            ->setEscape('')
            ->setHeaderOffset(0);
        $statement = (new Statement())->andWhereColumn('stock', '<', 'min');
        $count = iterator_count($statement->process($reader));

        assert(5000 === $count);
    }
}
