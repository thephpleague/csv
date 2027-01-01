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

use CallbackFilterIterator;
use Closure;
use Deprecated;
use Iterator;
use JsonSerializable;
use League\Csv\Schema\Inspector;
use League\Csv\Schema\Schema;
use League\Csv\Serializer\Denormalizer;
use League\Csv\Serializer\MappingFailed;
use League\Csv\Serializer\TypeCastingFailed;
use ReflectionException;
use SeekableIterator;
use SplFileObject;

use function array_fill_keys;
use function array_filter;
use function array_keys;
use function array_unique;
use function array_values;
use function count;
use function is_array;
use function is_int;
use function is_string;
use function iterator_count;
use function strlen;
use function substr;

use const STREAM_FILTER_READ;

/**
 * A class to parse and read records from a CSV document.
 *
 * @template TValue of array
 */
class Reader extends AbstractCsv implements TabularDataReader, JsonSerializable
{
    protected const int STREAM_FILTER_MODE = STREAM_FILTER_READ;

    protected ?int $header_offset = null;
    protected int $nb_records = -1;
    protected bool $is_empty_records_included = false;
    /** @var array<string> header record. */
    protected array $header = [];

    public static function from($filename, string $mode = 'r', $context = null): static
    {
        return parent::from($filename, $mode, $context);
    }

    /**
     * Selects the record to be used as the CSV header.
     *
     * Because the header is represented as an array, to be valid
     * a header MUST contain only unique string value.
     *
     * @param int|null $offset the header record offset
     *
     * @throws Exception if the offset is a negative integer
     */
    public function setHeaderOffset(?int $offset): static
    {
        if ($offset === $this->header_offset) {
            return $this;
        }

        null === $offset || -1 < $offset || throw InvalidArgument::dueToInvalidHeaderOffset($offset, __METHOD__);

        $this->header_offset = $offset;
        $this->resetProperties();

        return $this;
    }

    /**
     * Enables skipping empty records.
     */
    public function skipEmptyRecords(): static
    {
        if ($this->is_empty_records_included) {
            $this->is_empty_records_included = false;
            $this->nb_records = -1;
        }

        return $this;
    }

    /**
     * Disables skipping empty records.
     */
    public function includeEmptyRecords(): static
    {
        if (!$this->is_empty_records_included) {
            $this->is_empty_records_included = true;
            $this->nb_records = -1;
        }

        return $this;
    }

    /**
     * Tells whether empty records are skipped by the instance.
     */
    public function isEmptyRecordsIncluded(): bool
    {
        return $this->is_empty_records_included;
    }

    protected function resetProperties(): void
    {
        parent::resetProperties();

        $this->nb_records = -1;
        $this->header = [];
    }

    /**
     * Returns the header offset.
     */
    public function getHeaderOffset(): ?int
    {
        return $this->header_offset;
    }

    /**
     * @throws SyntaxError
     *
     * Returns the header record.
     */
    public function getHeader(): array
    {
        return match (true) {
            null === $this->header_offset,
            [] !== $this->header => $this->header,
            default => ($this->header = $this->setHeader($this->header_offset)),
        };
    }

    /**
     * Determines the CSV record header.
     *
     * @throws SyntaxError If the header offset is set and no record is found or is the empty array
     *
     * @return array<string>
     */
    protected function setHeader(int $offset): array
    {
        $header = [];
        /** @var array<string> $record */
        foreach ($this->getInnerIterator() as $key => $record) {
            if ($key === $offset) {
                $header = $record;
                break;
            }
        }

        return match (true) {
            [] === $header,
            [null] === $header,
            [false] === $header,
            [''] === $header && 0 === $offset => throw SyntaxError::dueToHeaderNotFound($offset),
            default => $header,
        };
    }

    /**
     * @throws Exception
     *
     * @return CallbackFilterIterator<int, array, SeekableIterator<int, array>>
     */
    protected function getInnerIterator(): CallbackFilterIterator
    {
        return new CallbackFilterIterator(
            $this->getSeekableIterator(),
            fn ($record): bool => is_array($record) && ($this->is_empty_records_included || $record !== [null])
        );
    }

    /**
     * @throws Exception
     *
     * @return SeekableIterator<int, array>
     */
    protected function getSeekableIterator(): SeekableIterator
    {
        $document = $this->getDocument();

        return $this->is_input_bom_included ? $document : new BomSkippingIterator($document);
    }

    /**
     * @throws Exception
     *
     * Returns the document as an Iterator.
     */
    protected function getDocument(): SplFileObject|Stream
    {
        // SplFileObject returns an empty record instead of false when it reads past
        // the last line; SKIP_EMPTY drops that read but keeps the empty lines.
        $flags = SplFileObject::READ_CSV;
        if ($this->document instanceof SplFileObject) {
            $flags |= SplFileObject::SKIP_EMPTY;
        }
        $this->document->setFlags($flags);
        $this->document->setCsvControl($this->delimiter, $this->enclosure, $this->escape);
        $this->document->rewind();

        return $this->document;
    }

    public function fetchColumn(string|int $index = 0): Iterator
    {
        return ResultSet::from($this)->fetchColumn($index);
    }

    public function value(int|string $column = 0): mixed
    {
        return $this->selectedColumnValue($this->first(), $column);
    }

    /**
     * @param array<string> $header
     *
     * @throws Exception
     */
    public function first(array $header = []): array
    {
        return $this->nth(0, $header);
    }

    /**
     * @param array<string> $header
     */
    public function last(array $header = []): array
    {
        return $this->getLastRecord($header);
    }

    /**
     * @param array<string> $header
     */
    protected function getLastRecord(array $header): array
    {
        foreach ($this->getRecords($header) as $record);

        return $record ?? [];
    }

    /**
     * @param class-string $className
     * @param array<string> $header
     *
     * @throws ReflectionException
     */
    public function lastAsObject(string $className, array $header = []): ?object
    {
        $lastRecord = $this->getLastRecord($header);

        return [] === $lastRecord ? null : Denormalizer::assign($className, $lastRecord);
    }

    /**
     * @param array<string> $header
     *
     * @throws Exception
     */
    public function nth(int $nth, array $header = []): array
    {
        0 <= $nth || throw InvalidArgument::dueToInvalidRecordOffset($nth, __METHOD__);

        $offset = 0;
        foreach ($this->getRecords($header) as $record) {
            if ($offset++ === $nth) {
                return $record;
            }
        }

        return [];
    }

    /**
     * @param class-string $className
     * @param array<string> $header
     *
     * @throws Exception
     * @throws ReflectionException
     */
    public function nthAsObject(int $nth, string $className, array $header = []): ?object
    {
        $record = $this->nth($nth, $header);

        return [] === $record ? null : Denormalizer::assign($className, $record);
    }

    /**
     * @param class-string $className
     * @param array<string> $header
     *
     * @throws Exception
     */
    public function firstAsObject(string $className, array $header = []): ?object
    {
        return $this->nthAsObject(0, $className, $header);
    }

    public function fetchPairs(string|int $offset_index = 0, string|int $value_index = 1): Iterator
    {
        return ResultSet::from($this)->fetchPairs($offset_index, $value_index);
    }

    /**
     * @throws Exception
     */
    public function count(): int
    {
        if (0 > $this->nb_records) {
            $this->nb_records = iterator_count($this->getRecords());
        }

        return $this->nb_records;
    }

    /**
     * @throws Exception
     */
    public function getIterator(): Iterator
    {
        return $this->getRecords();
    }

    /**
     * @throws Exception
     */
    public function jsonSerialize(): array
    {
        return array_values([...$this->getRecords()]);
    }

    /**
     * @param callable(array<mixed>, array-key=): (void|bool|null) $callback
     */
    public function each(callable $callback): bool
    {
        foreach ($this->mapRecords() as $offset => $record) {
            if (false === $callback($record, $offset)) {
                return false;
            }
        }

        return true;
    }

    /**
     * @param callable(array<mixed>, array-key=): bool $callback
     */
    public function exists(callable $callback): bool
    {
        foreach ($this->mapRecords() as $offset => $record) {
            if (true === $callback($record, $offset)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param callable(TInitial|null, array<mixed>, array-key=): TInitial $callback
     * @param TInitial|null $initial
     *
     * @template TInitial
     *
     * @return TInitial|null
     */
    public function reduce(callable $callback, mixed $initial = null): mixed
    {
        foreach ($this->mapRecords() as $offset => $record) {
            $initial = $callback($initial, $record, $offset);
        }

        return $initial;
    }

    /**
     * Run a map over each container members.
     *
     * @template TMap
     *
     * @param callable(array, int): TMap $callback
     *
     * @return Iterator<TMap>
     */
    public function map(callable $callback): Iterator
    {
        return MapIterator::fromIterable($this, $callback);
    }

    /**
     * @param array<string> $header
     */
    public function inferSchema(?Inspector $inspector = null, array $header = []): Schema
    {
        return ($inspector ?? Inspector::default())->schema($this, $header);
    }

    /**
     * @param array<string> $header
     */
    public function inferRecords(?Inspector $inspector = null, array $header = []): Iterator
    {
        return $this->inferSchema($inspector, $header)->parse($this, $header);
    }

    /**
     * @param array<string> $header
     */
    public function firstInferred(?Inspector $inspector = null, array $header = []): array
    {
        return $this->inferSchema($inspector, $header)->format($this->first($header));
    }

    /**
     * @param array<string> $header
     */
    public function lastInferred(?Inspector $inspector = null, array $header = []): array
    {
        return $this->inferSchema($inspector, $header)->format($this->last($header));
    }

    /**
     * @param int<0, max> $nth
     * @param array<string> $header
     *
     * @throws Exception
     */
    public function nthInferred(int $nth, ?Inspector $inspector = null, array $header = []): array
    {
        $record = $this->nth($nth, $header);

        return [] === $record ? [] : $this->inferSchema($inspector, $header)->format($record);
    }

    /**
     * @param array<string> $header
     */
    public function valueInferred(int|string $column = 0, ?Inspector $inspector = null, array $header = []): mixed
    {
        return $this->selectedColumnValue($this->firstInferred($inspector, $header), $column);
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
     * @param positive-int $recordsCount
     *
     * @throws InvalidArgument|SyntaxError
     *
     * @return iterable<TabularDataReader>
     */
    public function chunkBy(int $recordsCount): iterable
    {
        return ResultSet::from($this)->chunkBy($recordsCount);
    }

    /**
     * @param array<string> $headers
     */
    public function mapHeader(array $headers): TabularDataReader
    {
        return (new Statement())->process($this, $headers);
    }

    /**
     * @param Query\Predicate|Closure(array, array-key): bool $predicate
     *
     * @throws Exception|SyntaxError|ReflectionException
     */
    public function filter(Query\Predicate|Closure $predicate): TabularDataReader
    {
        return (new Statement())->where($predicate)->process($this);
    }

    /**
     * @param int<0, max> $offset
     * @param int<-1, max> $length
     *
     * @throws Exception|SyntaxError
     */
    public function slice(int $offset, int $length = -1): TabularDataReader
    {
        return (new Statement())->offset($offset)->limit($length)->process($this);
    }

    /**
     * @param Closure(mixed, mixed): int $orderBy
     *
     * @throws Exception|SyntaxError
     */
    public function sorted(Query\Sort|Closure $orderBy): TabularDataReader
    {
        return (new Statement())->orderBy($orderBy)->process($this);
    }

    /**
     * EXPERIMENTAL WARNING! This method implementation will change in the next major point release.
     *
     * Extract all found fragment identifiers for the specifield tabular data
     *
     * @experimental since version 9.12.0
     *
     * @throws SyntaxError
     *
     * @return iterable<int, TabularDataReader>
     */
    public function matching(string $expression): iterable
    {
        return (new FragmentFinder())->findAll($expression, $this);
    }

    /**
     * EXPERIMENTAL WARNING! This method implementation will change in the next major point release.
     *
     * Extract the first found fragment identifier of the tabular data or returns null
     *
     * @experimental since version 9.12.0
     *
     * @throws SyntaxError
     */
    public function matchingFirst(string $expression): ?TabularDataReader
    {
        return (new FragmentFinder())->findFirst($expression, $this);
    }

    /**
     * EXPERIMENTAL WARNING! This method implementation will change in the next major point release.
     *
     * Extract the first found fragment identifier of the tabular data or fail
     *
     * @experimental since version 9.12.0
     *
     * @throws SyntaxError
     * @throws FragmentNotFound
     */
    public function matchingFirstOrFail(string $expression): TabularDataReader
    {
        return (new FragmentFinder())->findFirstOrFail($expression, $this);
    }

    public function select(string|int ...$columns): TabularDataReader
    {
        return ResultSet::from($this)->select(...$columns);
    }

    public function selectAllExcept(string|int ...$columns): TabularDataReader
    {
        return ResultSet::from($this)->selectAllExcept(...$columns);
    }

    /**
     * @param array<string> $header
     *
     * @throws Exception
     *
     * @return Iterator<array-key, TValue>
     */
    public function getRecords(array $header = []): Iterator
    {
        return $this->combineHeader($this->prepareRecords(), $this->prepareHeader($header));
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
        /** @var array<string> $header */
        $header = $this->prepareHeader($header);
        $records = $this->combineHeader($this->prepareRecords(), $header);
        if ([] !== $header && [] !== $this->formatters) {
            // The denormalizer reads the fields by position.
            $nullRecord = array_fill_keys($header, null);
            $records = new MapIterator($records, static fn (array $record): array => RecordValues::inHeaderOrder($record, $nullRecord));
        }

        return Denormalizer::assignAll($className, $records, array_values($header));
    }

    /**
     * @throws Exception
     */
    protected function prepareRecords(): Iterator
    {
        if (null === $this->header_offset) {
            $records = $this->getInnerIterator();
        } elseif (self::class === static::class) {
            $records = new CallbackFilterIterator(
                $this->getSeekableIterator(),
                fn ($record, int $offset): bool => $offset !== $this->header_offset
                    && is_array($record)
                    && ($this->is_empty_records_included || [null] !== $record)
            );
        } else {
            // Subclasses may customize which records the inner iterator accepts.
            $records = $this->getInnerIterator();
            $records = new CallbackFilterIterator($records, fn (array $record, int $offset): bool => $offset !== $this->header_offset);
        }

        if ($this->is_empty_records_included) {
            $records = new MapIterator($records, fn (array $record): array => ([null] === $record) ? [] : $record);
        }

        return $records;
    }

    /**
     * @param array<string> $header
     *
     * @throws SyntaxError
     *
     * @return array<int|string>
     */
    protected function prepareHeader($header = []): array
    {
        $header === array_filter($header, is_string(...)) || throw SyntaxError::dueToInvalidHeaderColumnNames();

        return $this->computeHeader($header);
    }

    /**
     * Returns the header to be used for iteration.
     *
     * @param array<int|string> $header
     *
     * @throws SyntaxError If the header contains non unique column name
     *
     * @return array<int|string>
     */
    protected function computeHeader(array $header): array
    {
        if ([] === $header) {
            $header = $this->getHeader();
        }

        return match (true) {
            $header !== array_unique($header) => throw SyntaxError::dueToDuplicateHeaderColumnNames($header),
            [] !== array_filter(array_keys($header), fn (string|int $value): bool => !is_int($value) || $value < 0) => throw new SyntaxError('The header mapper indexes should only contain positive integer or 0.'),
            default => $header,
        };
    }

    /**
     * @param array<int|string> $header
     */
    protected function combineHeader(Iterator $iterator, array $header): Iterator
    {
        return $this->mapRecords($iterator, $header);
    }

    /**
     * @param array<int|string> $header
     *
     * @throws Exception
     *
     * @return Iterator<array-key, array>
     */
    private function mapRecords(?Iterator $iterator = null, array $header = []): Iterator
    {
        // Callback methods need the original header even if a formatter changes the keys.
        $restoreHeader = null === $iterator;
        if ($restoreHeader) {
            if (self::class !== static::class) {
                return ResultSet::from($this)->getRecords();
            }

            $iterator = $this->prepareRecords();
            $header = $this->prepareHeader();
        }

        $nullRecord = array_fill_keys($header, null);

        return new MapIterator($iterator, function (array $record) use ($header, $nullRecord, $restoreHeader): array {
            if ([] !== $header) {
                $mapped = [];
                foreach ($header as $offset => $name) {
                    $mapped[$name] = $record[$offset] ?? null;
                }
                $record = $mapped;
            }

            foreach ($this->formatters as $formatter) {
                $record = $formatter($record);
            }

            if ($restoreHeader && [] !== $header && [] !== $this->formatters) {
                $values = RecordValues::inHeaderOrder($record, $nullRecord);
                foreach ($header as $offset => $name) {
                    $mapped[$name] = $values[$offset] ?? null;
                }

                return $mapped;
            }

            return $record;
        });
    }

    /**
     * DEPRECATION WARNING! This method will be removed in the next major point release.
     *
     * Returns the row at a given offset.
     *
     * @deprecated
     * @throws Exception
     *
     * @deprecated since version 9.29 without any replacement
     * @codeCoverageIgnore
     */
    protected function seekRow(int $offset): array
    {
        $this->getDocument()->seek($offset);
        $record = $this->document->current();

        return match (true) {
            false === $record => [],
            default => (array) $record,
        };
    }

    /**
     * Strips the BOM sequence from a record.
     *
     * DEPRECATION WARNING! This method will be removed in the next major point release.
     *
     * @param array<string> $record
     *
     * @return array<string>
     *
     * @deprecated since version 9.29 without any replacement
     * @codeCoverageIgnore
     */
    protected function removeBOM(array $record, int $bom_length, string $enclosure): array
    {
        if ([] === $record || !is_string($record[0]) || 0 === $bom_length || strlen($record[0]) < $bom_length) {
            return $record;
        }

        $record[0] = substr($record[0], $bom_length);
        if ($enclosure.$enclosure !== substr($record[0].$record[0], strlen($record[0]) - 1, 2)) {
            return $record;
        }

        $record[0] = substr($record[0], 1, -1);

        return $record;
    }

    /**
     * Strips the BOM sequence from the returned records if necessary.
     *
     * DEPRECATION WARNING! This method will be removed in the next major point release.
     *
     * @deprecated since version 9.29 without any replacement
     * @codeCoverageIgnore
     */
    protected function stripBOM(Iterator $iterator, ?Bom $bom): Iterator
    {
        if (null === $bom) {
            return $iterator;
        }

        $bomLength = $bom->length();
        $mapper = function (array $record, int $index) use ($bomLength): array {
            if (0 !== $index) {
                return $record;
            }

            $record = $this->removeBOM($record, $bomLength, $this->enclosure);

            return match ($record) {
                [''] => [null],
                default => $record,
            };
        };

        return new CallbackFilterIterator(
            new MapIterator($iterator, $mapper),
            fn (array $record): bool => $this->is_empty_records_included || $record !== [null]
        );
    }

    /**
     * DEPRECATION WARNING! This method will be removed in the next major point release.
     *
     * @throws Exception
     *
     * @deprecated since version 9.23.0, use League\Csv\Resultset::fetchColumn() instead
     * @codeCoverageIgnore
     *
     * @see ResultSet::fetchColumn()
     */
    #[Deprecated(message:'use League\Csv\Resultset::fetchColumn() instead', since:'league/csv:9.23.0')]
    public function fetchColumnByName(string $name): Iterator
    {
        return ResultSet::from($this)->fetchColumnByName($name);
    }

    /**
     * DEPRECATION WARNING! This method will be removed in the next major point release.
     *
     * @throws Exception
     *
     * @deprecated since version 9.23.0, use League\Csv\Resultset::fetchColumn() instead
     * @codeCoverageIgnore
     *
     * @see ResultSet::fetchColumn()
     */
    #[Deprecated(message:'use League\Csv\Resultset::fetchColumn() instead', since:'league/csv:9.23.0')]
    public function fetchColumnByOffset(int $offset = 0): Iterator
    {
        return ResultSet::from($this)->fetchColumnByOffset($offset);
    }

    /**
     * DEPRECATION WARNING! This method will be removed in the next major point release.
     *
     * @see Reader::nth()
     * @deprecated since version 9.9.0, use League\Csv\Reader::nth() instead
     * @codeCoverageIgnore
     */
    #[Deprecated(message:'use League\Csv\Reader::nth() instead', since:'league/csv:9.9.0')]
    public function fetchOne(int $nth_record = 0): array
    {
        return $this->nth($nth_record);
    }

    /**
     * DEPRECATION WARNING! This method will be removed in the next major point release.
     *
     * @see Reader::getRecordsAsObject()
     * @deprecated Since version 9.15.0, use League\Csv\Reader::getRecordsAsObject() instead
     * @codeCoverageIgnore
     *
     * @param class-string $className
     * @param array<string> $header
     *
     * @throws Exception
     * @throws MappingFailed
     * @throws TypeCastingFailed
     */
    #[Deprecated(message:'use League\Csv\Reader::getRecordsAsObject() instead', since:'league/csv:9.15.0')]
    public function getObjects(string $className, array $header = []): Iterator
    {
        return $this->getRecordsAsObject($className, $header);
    }

    /**
     * DEPRECATION WARNING! This method will be removed in the next major point release.
     * @codeCoverageIgnore
     * @deprecated since version 9.27.0, use League\Csv\AbstractCsv::from() instead
     *
     * Returns a new instance from a file path.
     *
     * @param non-empty-string $open_mode
     * @param resource|null $context the resource context
     *
     * @throws UnavailableStream
     */
    #[Deprecated(message:'use League\Csv\AbstractCsv::from() instead', since:'league/csv:9.27.0')]
    public static function createFromPath(string $path, string $open_mode = 'r', $context = null): static
    {
        return parent::from($path, $open_mode, $context);
    }
}
