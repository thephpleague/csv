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

use Override;
use SeekableIterator;
use SplFileObject;

/**
 * @internal
 */
final readonly class BomSkippingIterator implements SeekableIterator
{
    private int $bomLength;

    public function __construct(private SplFileObject|Stream $document)
    {
        $this->bomLength = Bom::tryFromSequence($document)?->length() ?? 0;
    }

    public function fseek(int $offset, int $whence): int
    {
        return $this->document->fseek($offset, $whence);
    }

    public function seek(int $offset): void
    {
        $offset >= 0 || throw InvalidArgument::dueToInvalidSeekingPosition($offset, __METHOD__);

        $this->rewind();
        while ($this->key() !== $offset && $this->valid()) {
            $this->current();
            $this->next();
        }

        // this is added to keep
        // the postcondition deterministic
        $this->current();
    }

    public function current(): mixed
    {
        return $this->document->current();
    }

    #[Override]
    public function key(): int
    {
        return $this->document->key();
    }

    public function next(): void
    {
        $this->document->next();
    }

    public function rewind(): void
    {
        $this->document->rewind();
        if (0 !== $this->bomLength) {
            // The BOM is read instead of being seeked over: once converted by a stream
            // filter, its length may differ from the one it has in the document.
            $this->document->fread($this->bomLength);
        }
    }

    public function valid(): bool
    {
        return !$this->document->eof();
    }
}
