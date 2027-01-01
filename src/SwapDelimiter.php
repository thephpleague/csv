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

use php_user_filter;
use RuntimeException;
use TypeError;

use function ftell;
use function in_array;
use function is_array;
use function is_resource;
use function is_string;
use function str_contains;
use function str_replace;
use function strcspn;
use function stream_bucket_append;
use function stream_bucket_make_writeable;
use function stream_bucket_new;
use function stream_filter_register;
use function stream_get_filters;
use function stream_get_meta_data;
use function strlen;
use function substr;

use const PSFS_FEED_ME;
use const PSFS_PASS_ON;

final class SwapDelimiter extends php_user_filter
{
    private const string FILTER_NAME = 'string.league.csv.delimiter';
    public const string MODE_READ = 'read';
    public const string MODE_WRITE = 'write';
    private string $mode = '';
    private string $search = '';
    private string $replace = '';
    private string $enclosure = '"';
    private string $escape = '\\';
    /** Bytes held back because they may be completed by the next chunk. */
    private string $buffer = '';
    /** Current field being written, held back until its end is known. */
    private string $field = '';
    private bool $fieldEnclosed = false;
    private bool $inEnclosure = false;
    private bool $atFieldStart = true;
    private bool $atStreamStart = true;
    private ?string $streamStart = null;
    /** Number of bytes compared to recognize the start of the stream. */
    private const int STREAM_START_LENGTH = 32;

    public static function getFiltername(): string
    {
        return self::FILTER_NAME;
    }

    /**
     * Static method to register the class as a stream filter.
     */
    public static function register(): void
    {
        in_array(self::FILTER_NAME, stream_get_filters(), true) || stream_filter_register(self::FILTER_NAME, self::class);
    }

    /**
     * Static method to attach the stream filter to a CSV Reader or Writer instance.
     */
    public static function addTo(AbstractCsv $csv, string $inputDelimiter): void
    {
        self::register();

        $csv instanceof Reader
            ? StreamFilter::appendOnReadTo($csv, self::getFiltername(), [
                'mb_separator' => $inputDelimiter,
                'separator' => $csv->getDelimiter(),
                'enclosure' => $csv->getEnclosure(),
                'escape' => $csv->getEscape(),
                'mode' => self::MODE_READ,
            ])
            : StreamFilter::appendOnWriteTo($csv, self::getFiltername(), [
                'mb_separator' => $inputDelimiter,
                'separator' => $csv->getDelimiter(),
                'enclosure' => $csv->getEnclosure(),
                'escape' => $csv->getEscape(),
                'mode' => self::MODE_WRITE,
            ]);
    }

    /**
     * @param resource $stream
     *
     * @throws TypeError
     * @throws RuntimeException
     *
     * @return resource
     */
    public static function appendTo(mixed $stream, string $inputDelimiter, string $delimiter): mixed
    {
        self::register();
        $params = [
            'mb_separator' => $inputDelimiter,
            'separator' => $delimiter,
            'mode' => str_contains(stream_get_meta_data($stream)['mode'], 'r') ? self::MODE_READ : self::MODE_WRITE,
        ];

        return self::MODE_READ === $params['mode']
            ? StreamFilter::appendOnReadTo($stream, self::getFiltername(), $params)
            : StreamFilter::appendOnWriteTo($stream, self::getFiltername(), $params);
    }

    /**
     * @param resource $stream
     *
     * @throws TypeError
     * @throws RuntimeException
     *
     * @return resource
     */
    public static function prependTo(mixed $stream, string $inputDelimiter, string $delimiter): mixed
    {
        self::register();
        $params = [
            'mb_separator' => $inputDelimiter,
            'separator' => $delimiter,
            'mode' => str_contains(stream_get_meta_data($stream)['mode'], 'r') ? self::MODE_READ : self::MODE_WRITE,
        ];

        return self::MODE_READ === $params['mode']
            ? StreamFilter::prependOnReadTo($stream, self::getFiltername(), $params)
            : StreamFilter::prependOnWriteTo($stream, self::getFiltername(), $params);
    }

    public function onCreate(): bool
    {
        if (self::FILTER_NAME !== $this->filtername) {
            return false;
        }

        if (!is_array($this->params)) {
            return false;
        }

        $mode = $this->params['mode'] ?? '';
        $mb_separator = $this->params['mb_separator'] ?? '';
        $separator = $this->params['separator'] ?? '';
        $enclosure = $this->params['enclosure'] ?? '"';
        $escape = $this->params['escape'] ?? '\\';
        if (!is_string($mb_separator) || !is_string($separator) || !is_string($enclosure) || !is_string($escape)) {
            return false;
        }

        if (1 !== strlen($enclosure) || 1 < strlen($escape)) {
            return false;
        }

        [$this->search, $this->replace] = match ($mode) {
            self::MODE_READ => [$mb_separator, $separator],
            self::MODE_WRITE => [$separator, $mb_separator],
            default => ['', ''],
        };

        if (in_array('', [$this->replace, $this->search], true)) {
            return false;
        }

        $this->mode = $mode;
        $this->enclosure = $enclosure;
        $this->escape = $escape;
        $this->resetState();

        return true;
    }

    public function onClose(): void
    {
        $this->resetState();
        parent::onClose();
    }

    public function filter($in, $out, &$consumed, bool $closing): int
    {
        $chunk = '';
        while (null !== ($bucket = stream_bucket_make_writeable($in))) {
            $chunk .= $bucket->data;
            $consumed += $bucket->datalen;
        }

        // the stream was rewound: state held back belongs to the previous read
        // unless a BOM prefix is still held back, as its next bytes may repeat
        // the first one (the UTF-32BE BOM starts with two null bytes)
        if (!($this->atStreamStart && '' !== $this->buffer) && $this->isStartOfStream($chunk)) {
            $this->resetState();
        }

        $data = $this->buffer.$chunk;
        $this->buffer = '';

        $output = '';
        if ($this->atStreamStart && '' !== $data) {
            // a chunk may end inside a BOM, or with bytes that could still
            // grow into a longer one (the UTF-16LE BOM prefixes UTF-32LE)
            if (!$closing && $this->mayBeBomPrefix($data)) {
                $this->buffer = $data;

                return PSFS_FEED_ME;
            }

            $this->atStreamStart = false;
            $bom = Bom::tryFromSequence($data);
            if (null !== $bom) {
                $output = $bom->value;
                $data = substr($data, $bom->length());
            }
        }

        $output .= self::MODE_WRITE === $this->mode
            ? $this->swapOnWrite($data, $closing)
            : $this->swapOnRead($data, $closing);

        if ('' === $output) {
            return PSFS_FEED_ME;
        }

        Warning::cloak(function () use ($output, $out): void {
            stream_bucket_append($out, stream_bucket_new($this->stream, $output));
        });

        return PSFS_PASS_ON;
    }

    /**
     * Replaces the multibyte delimiter with the single-byte one, except
     * inside enclosed fields where it is part of the field value.
     */
    private function swapOnRead(string $data, bool $closing): string
    {
        $output = '';
        $offset = 0;
        $length = strlen($data);
        $searchLength = strlen($this->search);

        while ($offset < $length) {
            if ($this->inEnclosure) {
                $position = $offset + strcspn($data, $this->enclosureMask(), $offset);
                if ($position >= $length) {
                    $output .= substr($data, $offset);
                    break;
                }

                if ('' !== $this->escape && $data[$position] === $this->escape && $this->escape !== $this->enclosure) {
                    if ($position + 1 >= $length && !$closing) {
                        $output .= substr($data, $offset, $position - $offset);
                        $this->buffer = substr($data, $position);
                        break;
                    }

                    $output .= substr($data, $offset, $position - $offset + 2);
                    $offset = $position + 2;
                    continue;
                }

                // an enclosure character at the end of the chunk may be doubled in the next one
                if ($position + 1 >= $length && !$closing) {
                    $output .= substr($data, $offset, $position - $offset);
                    $this->buffer = substr($data, $position);
                    break;
                }

                if ($position + 1 < $length && $data[$position + 1] === $this->enclosure) {
                    $output .= substr($data, $offset, $position - $offset + 2);
                    $offset = $position + 2;
                    continue;
                }

                $output .= substr($data, $offset, $position - $offset + 1);
                $offset = $position + 1;
                $this->inEnclosure = false;
                $this->atFieldStart = false;
                continue;
            }

            $position = $offset + strcspn($data, $this->search[0].$this->enclosure."\r\n", $offset);
            if ($position >= $length) {
                $output .= substr($data, $offset);
                $this->atFieldStart = false;
                break;
            }

            $character = $data[$position];
            if ("\r" === $character || "\n" === $character) {
                $output .= substr($data, $offset, $position - $offset + 1);
                $offset = $position + 1;
                $this->atFieldStart = true;
                continue;
            }

            if ($character === $this->enclosure && $character !== $this->search[0]) {
                // an enclosure character only opens a field when it is its first character
                if ($this->atFieldStart && $position === $offset) {
                    $this->inEnclosure = true;
                }
                $output .= substr($data, $offset, $position - $offset + 1);
                $offset = $position + 1;
                $this->atFieldStart = false;
                continue;
            }

            // the delimiter may be split between two chunks
            if (!$closing && $position + $searchLength > $length
                && substr($this->search, 0, $length - $position) === substr($data, $position)) {
                $output .= substr($data, $offset, $position - $offset);
                $this->buffer = substr($data, $position);
                if ($position > $offset) {
                    $this->atFieldStart = false;
                }
                break;
            }

            if (substr($data, $position, $searchLength) === $this->search) {
                $output .= substr($data, $offset, $position - $offset).$this->replace;
                $offset = $position + $searchLength;
                $this->atFieldStart = true;
                continue;
            }

            $output .= substr($data, $offset, $position - $offset + 1);
            $offset = $position + 1;
            $this->atFieldStart = false;
        }

        return $output;
    }

    /**
     * Replaces the single-byte delimiter with the multibyte one, except
     * inside enclosed fields. A field containing the multibyte delimiter
     * is enclosed so that it stays a single field.
     */
    private function swapOnWrite(string $data, bool $closing): string
    {
        $output = '';
        $offset = 0;
        $length = strlen($data);
        $searchLength = strlen($this->search);

        while ($offset < $length) {
            if ($this->inEnclosure) {
                $position = $offset + strcspn($data, $this->enclosureMask(), $offset);
                if ($position >= $length) {
                    $this->field .= substr($data, $offset);
                    break;
                }

                if ('' !== $this->escape && $data[$position] === $this->escape && $this->escape !== $this->enclosure) {
                    if ($position + 1 >= $length && !$closing) {
                        $this->field .= substr($data, $offset, $position - $offset);
                        $this->buffer = substr($data, $position);
                        break;
                    }

                    $this->field .= substr($data, $offset, $position - $offset + 2);
                    $offset = $position + 2;
                    continue;
                }

                if ($position + 1 >= $length && !$closing) {
                    $this->field .= substr($data, $offset, $position - $offset);
                    $this->buffer = substr($data, $position);
                    break;
                }

                if ($position + 1 < $length && $data[$position + 1] === $this->enclosure) {
                    $this->field .= substr($data, $offset, $position - $offset + 2);
                    $offset = $position + 2;
                    continue;
                }

                $this->field .= substr($data, $offset, $position - $offset + 1);
                $offset = $position + 1;
                $this->inEnclosure = false;
                $this->atFieldStart = false;
                continue;
            }

            $position = $offset + strcspn($data, $this->search[0].$this->enclosure."\r\n", $offset);
            if ($position >= $length) {
                $this->field .= substr($data, $offset);
                $this->atFieldStart = false;
                break;
            }

            $character = $data[$position];
            if ("\r" === $character || "\n" === $character) {
                $this->field .= substr($data, $offset, $position - $offset);
                $output .= $this->flushField().$character;
                $offset = $position + 1;
                continue;
            }

            if ($character === $this->enclosure && $character !== $this->search[0]) {
                if ($this->atFieldStart && $position === $offset) {
                    $this->inEnclosure = true;
                    $this->fieldEnclosed = true;
                }
                $this->field .= substr($data, $offset, $position - $offset + 1);
                $offset = $position + 1;
                $this->atFieldStart = false;
                continue;
            }

            if (!$closing && $position + $searchLength > $length
                && substr($this->search, 0, $length - $position) === substr($data, $position)) {
                $this->field .= substr($data, $offset, $position - $offset);
                $this->buffer = substr($data, $position);
                if ($position > $offset) {
                    $this->atFieldStart = false;
                }
                break;
            }

            if (substr($data, $position, $searchLength) === $this->search) {
                $this->field .= substr($data, $offset, $position - $offset);
                $output .= $this->flushField().$this->replace;
                $offset = $position + $searchLength;
                continue;
            }

            $this->field .= substr($data, $offset, $position - $offset + 1);
            $offset = $position + 1;
            $this->atFieldStart = false;
        }

        if ($closing) {
            $output .= $this->flushField();
        }

        return $output;
    }

    private function flushField(): string
    {
        $field = $this->field;
        $enclosed = $this->fieldEnclosed;
        $this->field = '';
        $this->fieldEnclosed = false;
        $this->atFieldStart = true;

        if (!$enclosed && str_contains($field, $this->replace)) {
            return $this->enclosure
                .str_replace($this->enclosure, $this->enclosure.$this->enclosure, $field)
                .$this->enclosure;
        }

        return $field;
    }

    private function enclosureMask(): string
    {
        return '' !== $this->escape && $this->escape !== $this->enclosure
            ? $this->enclosure.$this->escape
            : $this->enclosure;
    }

    /**
     * Tells whether the data could still be completed into a BOM by the next chunk.
     */
    private function mayBeBomPrefix(string $data): bool
    {
        foreach (Bom::cases() as $bom) {
            if (strlen($data) < $bom->length() && substr($bom->value, 0, strlen($data)) === $data) {
                return true;
            }
        }

        return false;
    }

    private function resetState(): void
    {
        $this->buffer = '';
        $this->field = '';
        $this->fieldEnclosed = false;
        $this->inEnclosure = false;
        $this->atFieldStart = true;
        $this->atStreamStart = true;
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
        if ('' === $chunk || !is_resource($this->stream) || 0 !== ftell($this->stream)) {
            return false;
        }

        $head = substr($chunk, 0, self::STREAM_START_LENGTH);
        $this->streamStart ??= $head;

        return $head === $this->streamStart;
    }
}
