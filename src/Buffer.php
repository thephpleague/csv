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

use ArrayIterator;
use CallbackFilterIterator;
use Closure;
use Iterator;
use League\Csv\Query\Constraint\Criteria;
use League\Csv\Query\Predicate;
use League\Csv\Schema\Inspector;
use League\Csv\Schema\Schema;
use League\Csv\Serializer\Denormalizer;
use League\Csv\Serializer\MappingFailed;
use League\Csv\Serializer\TypeCastingFailed;
use mysqli_result;
use PDOStatement;
use PgSql\Result;
use ReflectionException;
use RuntimeException;
use SQLite3Result;
use Stringable;

use function array_combine;
use function array_diff;
use function array_diff_key;
use function array_fill_keys;
use function array_filter;
use function array_intersect_key;
use function array_is_list;
use function array_key_exists;
use function array_key_first;
use function array_key_last;
use function array_keys;
use function array_map;
use function array_push;
use function array_replace;
use function array_search;
use function array_unique;
use function array_values;
use function count;
use function is_int;
use function is_string;

final class Buffer implements TabularData
{
    public const int INCLUDE_HEADER = 1;
    public const int EXCLUDE_HEADER = 2;

    /** @var array<string>|array{} */
    private readonly array $header;
    /** @var array<array-key, null> */
    private readonly array $nullRecord;
    /** @var array<int, array<mixed>> */
    private array $rows = [];
    /** @var array<Closure(array): bool> callable collection to validate the record before insertion. */
    private array $validators = [];
    /** @var array<Closure(array): array> collection of Closure to format the record before reading. */
    private array $formatters = [];

    /**
     * @param list<string>|array{} $header
     *
     * @throws SyntaxError
     */
    public function __construct(array $header = [])
    {
        $this->header = match (true) {
            !array_is_list($header) => throw new SyntaxError('The header must be a list of unique column names.'),
            $header !== array_filter($header, is_string(...)) => throw SyntaxError::dueToInvalidHeaderColumnNames(),
            $header !== array_unique($header) => throw SyntaxError::dueToDuplicateHeaderColumnNames($header),
            default => $header,
        };
        $this->nullRecord = array_fill_keys($this->header, null);
    }

    /**
     * Returns a new instance from a tabular data implementing object.
     *
     * @throws RuntimeException|SyntaxError If the column names can not be found
     */
    public static function from(PDOStatement|Result|mysqli_result|SQLite3Result|TabularData|TabularDataProvider $dataStorage, int $options = self::INCLUDE_HEADER): self
    {
        if ($dataStorage instanceof TabularDataProvider) {
            $dataStorage = $dataStorage->getTabularData();
        }

        /** @var Iterator<int, array> $rows */
        $rows = $dataStorage instanceof TabularData ? $dataStorage->getRecords() : RdbmsResult::rows($dataStorage);
        $instance = new self(array_values(match (true) {
            self::EXCLUDE_HEADER === $options => [],
            $dataStorage instanceof TabularData => $dataStorage->getHeader(),
            default => RdbmsResult::columnNames($dataStorage),
        }));

        /**
         * @var int $offset
         * @var list<mixed> $row
         */
        foreach (new MapIterator($rows, fn (array $record): array => array_values($record)) as $offset => $row) {
            $instance->rows[$offset] = $row;
        }

        return $instance;
    }

    /**
     * @throws CannotInsertRecord
     * @throws Exception
     */
    public function to(TabularDataWriter $dataStorage, int $options = self::INCLUDE_HEADER): int
    {
        $bytes = 0;
        $header = $this->header;
        if (self::INCLUDE_HEADER === $options && [] !== $header) {
            $bytes += $dataStorage->insertOne($header);
        }

        /** @var Iterator<int, array<null|int|float|string|Stringable>> $records */
        $records = $this->getRecords();

        return $bytes + $dataStorage->insertAll($records);
    }

    public function isEmpty(): bool
    {
        return [] === $this->rows;
    }

    public function hasHeader(): bool
    {
        return [] !== $this->header;
    }

    public function recordCount(): int
    {
        return count($this->rows);
    }

    /**
     * @return list<string>|array{}
     */
    public function getHeader(): array
    {
        return $this->header;
    }

    /**
     * @throws SyntaxError
     *
     * @return Iterator<int, array>
     */
    public function getRecords(array $header = []): Iterator
    {
        return MapIterator::fromIterable($this->rows, function (array $row) use ($header): array {
            // Validate on first access, independently for each iterator.
            /** @var array<string>|null $validatedHeader */
            static $validatedHeader = null;

            return $this->rowToRecord($row, $validatedHeader ??= $this->filterHeader($header));
        });
    }

    /**
     * @template T of object
     * @param class-string<T> $className
     * @param array<string> $header
     *
     * @throws Exception
     * @throws MappingFailed
     * @throws TypeCastingFailed
     *
     * @return iterator<T>
     */
    public function getRecordsAsObject(string $className, array $header = []): Iterator
    {
        /** @var array<int, string> $columns */
        $columns = $header;

        return Denormalizer::assignAll($className, $this->getRecords($columns), array_values($this->filterHeader($header)));
    }

    /**
     * Run a map over each container members.
     *
     * @template TMap
     *
     * @param callable(array, int): TMap $callback
     *
     * @throws SyntaxError
     *
     * @return Iterator<TMap>
     */
    public function map(callable $callback): Iterator
    {
        return MapIterator::fromIterable($this->getRecords(), $callback);
    }

    /**
     * @param callable(TInitial|null, array<mixed>, array-key=): TInitial $callback
     * @param TInitial|null $initial
     *
     * @template TInitial
     *
     * @throws SyntaxError
     *
     * @return TInitial|null
     */
    public function reduce(callable $callback, mixed $initial = null): mixed
    {
        foreach ($this->rows as $offset => $row) {
            $record = $this->rowToRecord($row, $this->header);
            $initial = $callback($initial, $record, $offset);
        }

        return $initial;
    }

    /**
     * @param array<string> $header
     */
    public function inferSchema(?Inspector $inspector = null, array $header = []): Schema
    {
        return ($inspector ?? Inspector::default())->schema($this, $this->filterHeader($header));
    }

    /**
     * @param array<string> $header
     */
    public function inferRecords(?Inspector $inspector = null, array $header = []): Iterator
    {
        return $this->inferSchema($inspector, $this->filterHeader($header))->parse($this, $header);
    }

    /**
     * @param array<string> $header
     */
    public function firstInferred(?Inspector $inspector = null, array $header = []): array
    {
        $header = $this->filterHeader($header);

        return $this->inferSchema($inspector, $header)->format($this->first($header));
    }

    /**
     * @param array<string> $header
     */
    public function lastInferred(?Inspector $inspector = null, array $header = []): array
    {
        $header = $this->filterHeader($header);

        return $this->inferSchema($inspector, $header)->format($this->last($header));
    }

    /**
     * @param int<0, max> $nth
     * @param array<string> $header
     *
     * @throws InvalidArgument
     */
    public function nthInferred(int $nth, ?Inspector $inspector = null, array $header = []): array
    {
        $header = $this->filterHeader($header);

        return $this->inferSchema($inspector, $header)->format($this->nth($nth, $header));
    }

    /**
     * @param array<string> $header
     */
    public function valueInferred(int|string $column = 0, ?Inspector $inspector = null, array $header = []): mixed
    {
        return $this->selectedColumnValue($this->firstInferred($inspector, $this->filterHeader($header)), $column);
    }

    private function selectedColumnValue(array $record, int|string $column = 0): mixed
    {
        if ([] === $record) {
            return null;
        }

        if (is_string($column)) {
            return $record[$column] ?? null;
        }

        $record = array_values($record);
        if ($column < 0) {
            $column += count($record);
        }

        return $record[$column] ?? null;
    }

    /**
     * @param non-negative-int $nth
     * @param array<string> $header
     *
     * @throws InvalidArgument
     */
    public function nth(int $nth, array $header = []): array
    {
        $row = $this->nthRow($nth, __METHOD__);

        return [] !== $row ? $this->rowToRecord($row, $this->filterHeader($header)) : [];
    }

    /**
     * @template T of object
     *
     * @param non-negative-int $nth
     * @param class-string<T> $className
     * @param array<string> $header
     *
     * @throws InvalidArgument
     * @throws ReflectionException
     */
    public function nthAsObject(int $nth, string $className, array $header = []): ?object
    {
        $row = $this->nthRow($nth, __METHOD__);

        return [] !== $row
            ? Denormalizer::assign($className, $this->rowToRecord($row, $this->filterHeader($header)))
            : null;

    }

    public function firstOffset(): ?int
    {
        return array_key_first($this->rows);
    }

    /**
     * @param array<string> $header
     */
    public function first(array $header = []): array
    {
        return null === ($offset = $this->firstOffset()) ? [] : $this->rowToRecord($this->rows[$offset], $this->filterHeader($header));
    }

    public function value(int|string $column = 0): mixed
    {
        return $this->selectedColumnValue($this->first(), $column);
    }

    /**
     * @param class-string $className
     * @param array<string> $header
     *
     * @throws ReflectionException
     */
    public function firstAsObject(string $className, array $header = []): ?object
    {
        $offset = $this->firstOffset();
        if (null === $offset) {
            return null;
        }

        $row =  $this->rows[$offset] ?? [];
        if ([] === $row) {
            return null;
        }

        return Denormalizer::assign($className, $this->rowToRecord($row, $this->filterHeader($header)));
    }

    public function lastOffset(): ?int
    {
        return array_key_last($this->rows);
    }

    /**
     * @param array<string> $header
     */
    public function last(array $header = []): array
    {
        return null === ($offset = $this->lastOffset()) ? [] : $this->rowToRecord($this->rows[$offset], $this->filterHeader($header));
    }

    /**
     * @param class-string $className
     * @param array<string> $header
     *
     * @throws ReflectionException
     */
    public function lastAsObject(string $className, array $header = []): ?object
    {
        $offset = $this->lastOffset();
        if (null === $offset) {
            return null;
        }

        $row =  $this->rows[$offset] ?? [];

        return [] === $row ? null : Denormalizer::assign($className, $this->rowToRecord($row, $this->filterHeader($header)));
    }

    /**
     * @throws InvalidArgument
     */
    private function nthRow(int $nth, string $method): array
    {
        -1 < $nth || throw InvalidArgument::dueToInvalidRecordOffset($nth, $method);

        if (array_is_list($this->rows)) {
            return $this->rows[$nth] ?? [];
        }

        $i = 0;
        foreach ($this->rows as $row) {
            if ($nth === $i++) {
                return $row;
            }
        }

        return [];
    }

    public function fetchColumn(int|string $index = 0): Iterator
    {
        if (is_int($index)) {
            $index > -1 || throw InvalidArgument::dueToInvalidColumnIndex($index, 'offset', __METHOD__);
            [] === $this->header || array_key_exists($index, $this->header) || throw InvalidArgument::dueToInvalidColumnIndex($index, 'name', __METHOD__);
        } else {
            $offset = array_search($index, $this->header, true);
            false !== $offset || throw InvalidArgument::dueToInvalidColumnIndex($index, 'name', __METHOD__);
            $index = $offset;
        }

        $rows = new ArrayIterator($this->rows);
        if ([] === $this->header) {
            // Without a header, skip missing fields but keep explicit nulls.
            $rows = new CallbackFilterIterator($rows, static fn (array $row): bool => array_key_exists($index, $row));
        }

        return new MapIterator($rows, static fn (array $row) => $row[$index] ?? null);
    }

    /**
     * Adds a record validator.
     *
     * @param callable(array): bool $validator
     */
    public function addValidator(callable $validator, string $name): self
    {
        $this->validators[$name] = $validator instanceof Closure ? $validator : $validator(...);

        return $this;
    }

    /**
     * Adds a record formatter.
     *
     * @param callable(array): array $formatter
     */
    public function addFormatter(callable $formatter): self
    {
        $this->formatters[] = $formatter instanceof Closure ? $formatter : $formatter(...);

        return $this;
    }

    /**
     * @throws CannotInsertRecord
     */
    public function insert(array ...$records): int
    {
        [] !== $records || throw CannotInsertRecord::triggerOnValidation('@buffer_record_validation_on_insert', $records);

        array_push($this->rows, ...array_map($this->formatInsertRecord(...), $records));

        return count($records);
    }

    /**
     * @throws CannotInsertRecord
     * @throws SyntaxError
     */
    public function update(Predicate|Closure|callable $where, array $record): int
    {
        $record = $this->filterUpdateRecord($record);
        $predicate = $this->filterPredicate($where);
        $affectedRecords = 0;
        foreach ($this->rows as $offset => $row) {
            $current = $this->rowToRecord($row, $this->header);
            if (!$predicate($current, $offset)) {
                continue;
            }

            foreach ($record as $index => $value) {
                $current[$index] = $value;
            }

            $this->rows[$offset] = $this->validateRecord($current);
            ++$affectedRecords;
        }

        return $affectedRecords;
    }

    /**
     * @throws SyntaxError
     */
    public function delete(Predicate|Closure|callable $where): int
    {
        $predicate = $this->filterPredicate($where);
        $affectedRecords = 0;
        foreach ($this->rows as $offset => $row) {
            if (!$predicate($this->rowToRecord($row, $this->header), $offset)) {
                continue;
            }

            unset($this->rows[$offset]);
            ++$affectedRecords;
        }

        return $affectedRecords;
    }

    public function truncate(): void
    {
        $this->rows = [];
    }

    /**
     *
     * @throws SyntaxError
     * @return array<string>
     */
    private function filterHeader(array $header): array
    {
        if ([] === $header || $this->header === $header) {
            return $this->header;
        }

        foreach ($header as $key => $_) {
            is_int($key) || throw new SyntaxError('The header must be a list of unique column names.');
        }

        foreach ($header as $name) {
            is_string($name) || throw SyntaxError::dueToInvalidHeaderColumnNames();
        }

        $header === array_unique($header) || throw SyntaxError::dueToDuplicateHeaderColumnNames($header);

        return $header;
    }

    /**
     * @throws CannotInsertRecord
     */
    private function formatInsertRecord(array $record): array
    {
        $this->filterInsertRecord($record) || throw CannotInsertRecord::triggerOnValidation('@buffer_record_validation_on_insert', $record);

        return $this->validateRecord(match (true) {
            [] === $this->header => !array_is_list($record) ? array_values($record) : $record,
            array_is_list($record) => array_combine($this->header, $record),
            default => array_replace($this->nullRecord, $record),
        });
    }

    private function filterInsertRecord(array $record): bool
    {
        if ([] === $this->header) {
            return true;
        }

        if (array_is_list($record)) {
            return count($record) === count($this->header);
        }

        // The template uses the same PHP array keys as the record, including numeric names.
        return count($record) === count($this->nullRecord) && [] === array_diff_key($record, $this->nullRecord);
    }

    /**
     * @throws CannotInsertRecord
     */
    private function filterUpdateRecord(array $record): array
    {
        [] !== $record || throw CannotInsertRecord::triggerOnValidation('@buffer_record_validation_on_update', $record);
        $offsets = array_keys($record);
        if ([] === $this->header) {
            return $offsets === array_filter($offsets, is_int(...)) ? $record : throw CannotInsertRecord::triggerOnValidation('@buffer_record_validation_on_update', $record);
        }

        if (!array_is_list($record) && [] === array_diff($offsets, $this->header)) {
            return $record;
        }

        if (array_is_list($record)) {
            $record = array_intersect_key($record, $this->header);
        }

        [] === array_diff_key($record, $this->header) || throw CannotInsertRecord::triggerOnValidation('@buffer_record_validation_on_update', $record);

        $recordByName = [];
        foreach ($record as $offset => $value) {
            $recordByName[$this->header[$offset]] = $value;
        }

        return $recordByName;
    }

    /**
     * Validates a record.
     *
     * @throws CannotInsertRecord If the validation failed
     */
    private function validateRecord(array $record): array
    {
        foreach ($this->formatters as $formatter) {
            $record = $formatter($record);
        }
        foreach ($this->validators as $name => $validator) {
            true === $validator($record) || throw CannotInsertRecord::triggerOnValidation($name, $record);
        }

        if (array_is_list($record)) {
            return $record;
        }

        // Match the fields by name in case a formatter changed their order.
        if ([] === array_diff_key($this->nullRecord, $record)) {
            $record = array_replace($this->nullRecord, $record);
        }

        return array_values($record);
    }

    private function filterPredicate(Predicate|Closure|callable $predicate): Predicate
    {
        return $predicate instanceof Predicate ? $predicate : Criteria::all($predicate);
    }

    /**
     * @param array<string> $header
     */
    private function rowToRecord(array $row, array $header): array
    {
        if ([] === $header) {
            return $row;
        }

        $record = [];
        foreach ($header as $offset => $headerName) {
            $record[$headerName] = $row[$offset] ?? null;
        }

        return $record;
    }
}
