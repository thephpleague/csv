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

use Deprecated;
use OutOfRangeException;
use php_user_filter;
use RuntimeException;
use Throwable;
use TypeError;

use function array_reduce;
use function ftell;
use function get_debug_type;
use function get_resource_type;
use function in_array;
use function is_array;
use function is_resource;
use function is_string;
use function mb_check_encoding;
use function mb_convert_encoding;
use function mb_list_encodings;
use function min;
use function preg_match;
use function str_starts_with;
use function stream_bucket_append;
use function stream_bucket_make_writeable;
use function stream_bucket_new;
use function stream_filter_register;
use function stream_get_filters;
use function strlen;
use function strtolower;
use function substr;
use function trigger_error;

use const E_USER_WARNING;
use const PSFS_ERR_FATAL;
use const PSFS_FEED_ME;
use const PSFS_PASS_ON;
use const STREAM_FILTER_READ;
use const STREAM_FILTER_WRITE;

/**
 * Converts resource stream or tabular data content charset.
 */
class CharsetConverter extends php_user_filter
{
    public const string FILTERNAME = 'convert.league.csv';
    public const string BOM_SEQUENCE = 'bom_sequence';
    public const string SKIP_BOM_SEQUENCE = 'skip_bom_sequence';
    protected const string MODE = 'mode';
    protected const string MODE_READ = 'read';
    protected const string MODE_WRITE = 'write';

    protected string $input_encoding = 'UTF-8';
    protected string $output_encoding = 'UTF-8';
    protected bool $skipBomSequence =  false;
    protected bool $bomSequenceParsed = false;
    protected string $buffer = '';
    protected ?Bom $bom = null;
    protected string $mode = self::MODE_READ;
    /** First bytes of the stream, used to recognize its start once the stream is rewound. */
    protected ?string $streamStart = null;
    /** Number of bytes compared to recognize the start of the stream. */
    protected const STREAM_START_LENGTH = 32;
    /** Longest incomplete multibyte sequence that can be found at the end of a chunk. */
    protected const MAX_INCOMPLETE_SEQUENCE_LENGTH = 4;
    /** Maximum number of bytes buffered while waiting for the end of a split multibyte sequence. */
    protected const MAX_BUFFER_LENGTH = 65536;
    /** Whether the buffer holds an incomplete multibyte sequence left over from the previous chunk. */
    protected bool $hasTail = false;

    /**
     * Static method to register the class as a stream filter.
     */
    public static function register(): void
    {
        $filter_name = self::FILTERNAME.'.*';

        in_array($filter_name, stream_get_filters(), true) || stream_filter_register($filter_name, self::class);
    }

    /**
     * Static method to add the stream filter to a {@link AbstractCsv} object.
     */
    public static function addTo(AbstractCsv $csv, string $input_encoding, string $output_encoding, ?array $params = null): AbstractCsv
    {
        self::register();

        $params ??= [];

        if ($csv instanceof Reader) {
            $params[self::MODE] ??= self::MODE_READ;

            return $csv->appendStreamFilterOnRead(self::getFiltername($input_encoding, $output_encoding), $params);
        }

        $params[self::MODE] ??= self::MODE_WRITE;

        return $csv->appendStreamFilterOnWrite(self::getFiltername($input_encoding, $output_encoding), $params);
    }

    /**
     * Static method to add the stream filter to a {@link Reader} object to handle BOM skipping.
     *
     * @param Reader|resource $document
     *
     * @throws InvalidArgument|UnavailableFeature
     *
     * @return ($document is Reader ? Reader : resource)
     */
    public static function addBOMSkippingTo(mixed $document, string $output_encoding = 'UTF-8'): mixed
    {
        self::register();

        if ($document instanceof Reader) {
            $document->appendStreamFilterOnRead(
                self::getFiltername((Bom::tryFrom($document->getInputBOM()) ?? Bom::Utf8)->encoding(), $output_encoding),
                [self::BOM_SEQUENCE => self::SKIP_BOM_SEQUENCE, self::MODE => self::MODE_READ]
            );

            return $document;
        }

        return self::appendFilter(
            $document,
            STREAM_FILTER_READ,
            (Bom::tryFromSequence($document) ?? Bom::Utf8)->encoding(),
            $output_encoding,
            [self::BOM_SEQUENCE => self::SKIP_BOM_SEQUENCE, self::MODE => self::MODE_READ]
        );
    }

    /**
     * @param resource $stream
     *
     * @throws TypeError|RuntimeException
     *
     * @return resource
     */
    public static function appendOnReadTo(mixed $stream, string $input_encoding = 'UTF-8', string $output_encoding = 'UTF-8'): mixed
    {
        return self::appendFilter($stream, STREAM_FILTER_READ, $input_encoding, $output_encoding);
    }

    /**
     * @param resource $stream
     *
     * @throws TypeError|RuntimeException
     *
     * @return resource
     */
    public static function appendOnWriteTo(mixed $stream, string $input_encoding = 'UTF-8', string $output_encoding = 'UTF-8'): mixed
    {
        return self::appendFilter($stream, STREAM_FILTER_WRITE, $input_encoding, $output_encoding);
    }

    /**
     * @param resource $stream
     *
     * @throws TypeError|RuntimeException
     *
     * @return resource
     */
    public static function prependOnReadTo(mixed $stream, string $input_encoding = 'UTF-8', string $output_encoding = 'UTF-8'): mixed
    {
        return self::prependFilter($stream, STREAM_FILTER_READ, $input_encoding, $output_encoding);
    }

    /**
     * @param resource $stream
     *
     * @throws TypeError|RuntimeException
     *
     * @return resource
     */
    public static function prependOnWriteTo(mixed $stream, string $input_encoding = 'UTF-8', string $output_encoding = 'UTF-8'): mixed
    {
        return self::prependFilter($stream, STREAM_FILTER_WRITE, $input_encoding, $output_encoding);
    }

    /**
     * @param resource $stream
     *
     * @throws TypeError|RuntimeException|Throwable
     *
     * @return resource
     */
    final protected static function appendFilter(mixed $stream, int $mode, string $input_encoding = 'UTF-8', string $output_encoding = 'UTF-8', array $params = []): mixed
    {
        self::register();
        $filtername = self::getFiltername($input_encoding, $output_encoding);
        $params[self::MODE] = STREAM_FILTER_WRITE === $mode ? self::MODE_WRITE : self::MODE_READ;

        /** @var resource|false $filter */
        $filter = Warning::cloak(stream_filter_append(...), self::filterStream($stream), $filtername, $mode, $params);
        is_resource($filter) || throw new RuntimeException('Could not append the registered stream filter: '.$filtername);

        return $filter;
    }

    /**
     * @param resource $stream
     *
     * @throws TypeError|RuntimeException|Throwable
     *
     * @return resource
     */
    final protected static function prependFilter(mixed $stream, int $mode, string $input_encoding = 'UTF-8', string $output_encoding = 'UTF-8', array $params = []): mixed
    {
        self::register();
        $filtername = self::getFiltername($input_encoding, $output_encoding);
        $params[self::MODE] = STREAM_FILTER_WRITE === $mode ? self::MODE_WRITE : self::MODE_READ;

        /** @var resource|false $filter */
        $filter = Warning::cloak(stream_filter_prepend(...), self::filterStream($stream), $filtername, $mode, $params);
        is_resource($filter) || throw new RuntimeException('Could not append the registered stream filter: '.$filtername);

        return $filter;
    }

    /**
     * @param resource $stream
     *
     * @throws TypeError|RuntimeException|Throwable
     *
     * @return resource
     */
    final protected static function filterStream(mixed $stream): mixed
    {
        is_resource($stream) || throw new TypeError('Argument passed must be a stream resource, '.get_debug_type($stream).' given.');
        'stream' === ($type = get_resource_type($stream)) || throw new TypeError('Argument passed must be a stream resource, '.$type.' resource given');

        return $stream;
    }

    /**
     * Static method to return the stream filter filtername.
     */
    public static function getFiltername(string $input_encoding, string $output_encoding): string
    {
        return self::FILTERNAME.'.'.self::filterEncoding($input_encoding).'/'.self::filterEncoding($output_encoding);
    }

    /**
     * Filter encoding charset.
     *
     * @throws OutOfRangeException if the charset is malformed or unsupported
     */
    final protected static function filterEncoding(string $encoding): string
    {
        /** @var array<string, string>|null $encoding_list */
        static $encoding_list;

        $encoding_list ??= array_reduce(mb_list_encodings(), fn (array $list, string $encoding): array => [...$list, ...[strtolower($encoding) => $encoding]], []);

        return $encoding_list[strtolower($encoding)] ?? throw new OutOfRangeException('The submitted charset '.$encoding.' is not supported by the mbstring extension.');
    }

    public function onCreate(): bool
    {
        $prefix = self::FILTERNAME.'.';
        if (!str_starts_with($this->filtername, $prefix)) {
            return false;
        }

        $encodings = substr($this->filtername, strlen($prefix));
        if (1 !== preg_match(',^(?<input>[-\w]+)/(?<output>[-\w]+)$,', $encodings, $matches)) {
            return false;
        }

        $skipBomSequence = false;
        $mode = self::MODE_READ;
        if (is_array($this->params)) {
            $skipBomSequence = isset($this->params[self::BOM_SEQUENCE])
                && self::SKIP_BOM_SEQUENCE === $this->params[self::BOM_SEQUENCE];
            $mode = $this->params[self::MODE] ?? self::MODE_READ;
            if (!in_array($mode, [self::MODE_READ, self::MODE_WRITE], true)) {
                return false;
            }
        }

        try {
            $this->input_encoding = self::filterEncoding($matches['input']);
            $this->output_encoding = self::filterEncoding($matches['output']);
            $this->skipBomSequence = $skipBomSequence;
            $this->mode = $mode;
            $this->bomSequenceParsed = false;
            $this->buffer = '';
            $this->bom = null;
            $this->streamStart = null;
            $this->hasTail = false;
        } catch (OutOfRangeException) {
            return false;
        }

        return true;
    }

    public function onClose(): void
    {
        $this->buffer = '';
        $this->hasTail = false;
        $this->streamStart = null;
        $this->bom = null;
        $this->bomSequenceParsed = false;
        $this->mode = self::MODE_READ;
    }

    public function filter($in, $out, &$consumed, bool $closing): int
    {
        $inputBuffer = $this->buffer;
        $heldLength = strlen($inputBuffer);
        $this->buffer = '';

        while (null !== ($bucket = stream_bucket_make_writeable($in))) {
            $inputBuffer .= $bucket->data;
            $consumed += $bucket->datalen;
        }

        // The filter is not told when the stream is rewound: what was held back
        // belongs to the previous read and must not end up in front of the first record.
        if ($this->hasTail && $this->isStartOfStream(substr($inputBuffer, $heldLength))) {
            $inputBuffer = substr($inputBuffer, $heldLength);
            $heldLength = 0;
        }

        if ('' === $inputBuffer && !$closing) {
            return PSFS_FEED_ME;
        }

        if (self::MODE_READ === $this->mode) {
            // we reset the BOM parsing to allow skipping the BOM if needed once the stream is rewound
            if ($this->bomSequenceParsed && null !== $this->bom && $this->isStartOfStream(substr($inputBuffer, $heldLength))) {
                $this->bomSequenceParsed = false;
            }

            // parsing and optionally removing the BOM sequence
            if (!$this->bomSequenceParsed) {
                if (!$closing && self::isPossibleBomSequence($inputBuffer)) {
                    $this->buffer = $inputBuffer;

                    return PSFS_FEED_ME;
                }

                $this->streamStart ??= substr($inputBuffer, 0, self::STREAM_START_LENGTH);
                $this->bom ??= Bom::tryFromSequence($inputBuffer);
                if (null !== $this->bom && ($this->skipBomSequence || $this->hasBomForGenericEncoding())) {
                    $inputBuffer = substr($inputBuffer, $this->bom->length());
                }

                $this->bomSequenceParsed = true;
            }
        }

        // detecting the correct input BOM
        $inputEncoding = null !== $this->bom && $this->hasBomForGenericEncoding() ? $this->bom->encoding() : $this->input_encoding;

        // If the content ends with an incomplete multibyte sequence (a character split
        // between two chunks) we store it and ask for more content, as long as the
        // stored content stays small. Any other invalid byte sequence cannot be fixed
        // by reading more data: it is converted right away instead of buffering (and
        // re-validating on every chunk) the whole remaining stream.
        $tail = '';
        if (!$closing && !mb_check_encoding($inputBuffer, $inputEncoding)) {
            $validLength = self::validPrefixLength($inputBuffer, $inputEncoding);
            if (null !== $validLength) {
                if (strlen($inputBuffer) <= self::MAX_BUFFER_LENGTH) {
                    $this->buffer = $inputBuffer;

                    return PSFS_FEED_ME;
                }

                $tail = substr($inputBuffer, $validLength);
                $inputBuffer = substr($inputBuffer, 0, $validLength);
            } else {
                // invalid bytes that cannot be fixed must not take a split character down with them
                $length = strlen($inputBuffer) - self::incompleteTailLength($inputBuffer, $inputEncoding);
                $tail = substr($inputBuffer, $length);
                $inputBuffer = substr($inputBuffer, 0, $length);
            }
        }

        try {
            Warning::cloak(function () use ($inputBuffer, $inputEncoding, $out, $closing): void {
                if (!$closing || is_resource($this->stream)) {
                    $outputBuffer = (string) mb_convert_encoding($inputBuffer, $this->output_encoding, $inputEncoding);
                    /** @var resource $stream */
                    $stream = $this->stream;
                    $streamBucket = stream_bucket_new($stream, $outputBuffer);

                    stream_bucket_append($out, $streamBucket);
                }
            });

            return PSFS_PASS_ON;
        } catch (Throwable $exception) {
            trigger_error('An error occurred while executing the stream filter `'.self::FILTERNAME.'`: '.$exception->getMessage(), E_USER_WARNING);

            return PSFS_ERR_FATAL;
        } finally {
            $this->buffer = $tail;
            $this->hasTail = '' !== $tail;
        }
    }

    /**
     * Tells whether the chunk is the start of the stream.
     *
     * The filter is not told when the stream is rewound, so the stream position is used.
     * A single read larger than a chunk stays at position 0 until it returns, so a chunk
     * at position 0 must also start with the same bytes as the stream.
     */
    private function isStartOfStream(string $chunk): bool
    {
        return !('' === $chunk || null === $this->streamStart || !is_resource($this->stream) || 0 !== ftell($this->stream))
            && substr($chunk, 0, self::STREAM_START_LENGTH) === $this->streamStart;
    }

    private static function isPossibleBomSequence(string $sequence): bool
    {
        foreach (Bom::cases() as $bom) {
            if (
                strlen($sequence) < $bom->length()
                && str_starts_with($bom->value, $sequence)
            ) {
                return true;
            }
        }

        return false;
    }

    private function hasBomForGenericEncoding(): bool
    {
        return null !== $this->bom
            && in_array($this->input_encoding, ['UTF-16', 'UTF-32'], true)
            && str_starts_with($this->bom->encoding(), $this->input_encoding);
    }

    /**
     * Returns the length of the valid content when the only invalid bytes
     * are an incomplete multibyte sequence at the end of the buffer, null otherwise.
     */
    private static function validPrefixLength(string $buffer, string $encoding): ?int
    {
        $maxLength = min(self::MAX_INCOMPLETE_SEQUENCE_LENGTH, strlen($buffer));
        for ($length = 1; $length <= $maxLength; ++$length) {
            $head = substr($buffer, 0, -$length);
            if ('' === $head || mb_check_encoding($head, $encoding)) {
                return strlen($head);
            }
        }

        return null;
    }

    /**
     * Returns the length of the incomplete multibyte sequence found at the end of a
     * buffer which also contains invalid bytes: removing it only removes what the
     * conversion replaces, whereas cutting a complete character changes the output.
     */
    private static function incompleteTailLength(string $buffer, string $encoding): int
    {
        $convert = static function (string $content) use ($encoding): string {
            $converted = Warning::cloak(mb_convert_encoding(...), $content, 'UTF-8', $encoding);

            return is_string($converted) ? $converted : '';
        };

        // the longest match wins: mbstring may replace an incomplete sequence with a single
        // "?", so cutting only its last byte would also look like a safe cut.
        $converted = $convert($buffer);
        for ($length = min(self::MAX_INCOMPLETE_SEQUENCE_LENGTH - 1, strlen($buffer)); $length > 0; --$length) {
            if (!mb_check_encoding(substr($buffer, -$length), $encoding) && str_starts_with($converted, $convert(substr($buffer, 0, -$length)))) {
                return $length;
            }
        }

        return 0;
    }

    /**
     * Converts Csv records collection into UTF-8.
     */
    public function convert(iterable $records): iterable
    {
        return $this->output_encoding === $this->input_encoding
            ? $records
            : MapIterator::fromIterable($records, $this);
    }

    /**
     * Enable using the class as a formatter for the {@link Writer}.
     *
     * @param array<int|float|string|null> $record
     */
    public function __invoke(array $record): array
    {
        $outputRecord = [];
        foreach ($record as $offset => $value) {
            [$newOffset, $newValue] = $this->encodeField($value, $offset);
            $outputRecord[$newOffset] = $newValue;
        }

        return $outputRecord;
    }

    /**
     * Walker method to convert the offset and the value of a CSV record field.
     *
     * @return array{0: int|string, 1: int|float|string|null}
     */
    final protected function encodeField(int|float|string|null $value, int|string $offset): array
    {
        if (is_string($value)) {
            /** @var string $value */
            $value = mb_convert_encoding($value, $this->output_encoding, $this->input_encoding);
        }

        if (is_string($offset)) {
            /** @var string $offset */
            $offset = mb_convert_encoding($offset, $this->output_encoding, $this->input_encoding);
        }

        return [$offset, $value];
    }

    /**
     * Sets the records input encoding charset.
     */
    public function inputEncoding(string $encoding): self
    {
        $encoding = self::filterEncoding($encoding);
        if ($encoding === $this->input_encoding) {
            return $this;
        }

        $clone = clone $this;
        $clone->input_encoding = $encoding;

        return $clone;
    }

    /**
     * Sets the records output encoding charset.
     */
    public function outputEncoding(string $encoding): self
    {
        $encoding = self::filterEncoding($encoding);
        if ($encoding === $this->output_encoding) {
            return $this;
        }

        $clone = clone $this;
        $clone->output_encoding = $encoding;

        return $clone;
    }

    /**
     * DEPRECATION WARNING! This method will be removed in the next major point release.
     *
     * @codeCoverageIgnore
     * @see self::appendOnReadTo()
     * @see self::appendOnWriteTo()
     * @deprecated since version 9.22.0, use League\Csv\CharserConverter::appendOnReadTo() or League\Csv\CharserConverter::appendOnWriteTo() instead
     *
     * @param resource $stream
     *
     * @throws TypeError
     * @throws RuntimeException
     *
     * @return resource
     */
    #[Deprecated(message:'use League\Csv\CharserConverter::appendOnReadTo() or League\Csv\CharserConverter::appendOnWriteTo() instead', since:'league/csv:9.22.0')]
    public static function appendTo($stream, string $input_encoding = 'UTF-8', string $output_encoding = 'UTF-8'): mixed
    {
        return self::appendFilter($stream, 0, $input_encoding, $output_encoding);
    }

    /**
     * DEPRECATION WARNING! This method will be removed in the next major point release.
     *
     * @codeCoverageIgnore
     * @see self::prependOnReadTo()
     * @see self::prependOnWriteTo()
     * @deprecated since version 9.22.0, use League\Csv\CharserConverter::prependOnReadTo() or League\Csv\CharserConverter::prependOnWriteTo() instead
     *
     * @param resource $stream
     *
     * @throws TypeError
     * @throws RuntimeException
     *
     * @return resource
     */
    #[Deprecated(message:'use League\Csv\CharserConverter::prependOnReadTo() or League\Csv\CharserConverter::prependOnWriteTo() instead', since:'league/csv:9.22.0')]
    public static function prependTo(mixed $stream, string $input_encoding = 'UTF-8', string $output_encoding = 'UTF-8'): mixed
    {
        return self::prependFilter($stream, 0, $input_encoding, $output_encoding);
    }
}
