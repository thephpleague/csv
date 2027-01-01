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

use function array_diff_key;
use function array_is_list;
use function array_replace;
use function array_values;

/**
 * Matches the fields of a record with the columns of a header.
 *
 * @internal used internally to read or store records changed by a formatter
 */
final class RecordValues
{
    /**
     * Returns the record values in the header order.
     *
     * The fields are matched by name as long as the record uses the header names, a formatter
     * may have removed, added or reordered some of them. Otherwise, they are matched by position.
     *
     * @param array<array-key, mixed> $record
     * @param array<array-key, null> $nullRecord the header names as keys
     *
     * @return list<mixed>
     */
    public static function inHeaderOrder(array $record, array $nullRecord): array
    {
        if (!array_is_list($record)
            && ([] === array_diff_key($record, $nullRecord) || [] === array_diff_key($nullRecord, $record))
        ) {
            $record = array_replace($nullRecord, $record);
        }

        return array_values($record);
    }
}
