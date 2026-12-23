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

namespace League\Csv\Query;

use ArrayIterator;
use Deprecated;
use IteratorIterator;
use League\Csv\MapIterator;
use LimitIterator;

final readonly class Limit
{
    public function __construct(
        public int $offset,
        public int $length,
    ) {
        0 <= $this->offset || throw new QueryException(self::class.' expects the offset to be greater or equal to 0, '.$this->offset.' given.');
        -2 < $this->length || throw new QueryException(self::class.' expects the length to be greater or equal to -1, '.$this->length.' given.');
    }

    /**
     * DEPRECATION WARNING! This method will be removed in the next major point release.
     *
     * @see Limit::__construct()
     * @deprecated Since version 9.25.0
     * @codeCoverageIgnore
     */
    #[Deprecated(message:'use League\Csv\Query\Limit::__construct() instead', since:'league/csv:9.25.0')]
    public static function new(int $offset, int $length): self
    {
        return new self($offset, $length);
    }

    /**
     * Allows iteration over a limited subset of items in an iterable structure.
     */
    public function slice(iterable $value): LimitIterator
    {
        $iterator = MapIterator::toIterator($value);
        // LimitIterator uses ArrayIterator::seek(), which throws when the offset is past the last item.
        if ($iterator instanceof ArrayIterator) {
            $iterator = new IteratorIterator($iterator);
        }

        return new LimitIterator($iterator, $this->offset, $this->length);
    }
}
