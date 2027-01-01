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

use Closure;
use Deprecated;
use Dom\Element;
use Dom\XMLDocument;
use DOMDocument;
use DOMElement;
use DOMException;
use Exception;
use RuntimeException;
use Stringable;
use Throwable;
use ValueError;

use function class_exists;
use function extension_loaded;
use function in_array;
use function preg_replace;
use function is_bool;
use function strtolower;
use function strtoupper;

/**
 * Converts tabular data into a DOMDocument object.
 */
class XMLConverter
{
    /** XML Root name. */
    protected string $root_name = 'csv';
    /** XML Node name. */
    protected string $record_name = 'row';
    /** XML Item name. */
    protected ?string $field_name = 'cell';
    /** XML column attribute name. */
    protected string $column_attr = '';
    /** XML offset attribute name. */
    protected string $offset_attr = '';
    /** @var ?Closure(array, array-key): array */
    protected ?Closure $formatter = null;

    /**
     *
     * @throws RuntimeException If the extension is not present
     * @throws ValueError If the XML class used is invalid
     */
    private static function newXmlDocument(string $xml_class): DOMDocument|XMLDocument
    {
        return match (true) {
            !extension_loaded('dom') => throw new RuntimeException('The DOM extension is not loaded.'),
            !in_array($xml_class, [XMLDocument::class , DOMDocument::class], true) => throw new ValueError('The xml class is invalid.'),
            XMLDocument::class === $xml_class && class_exists(XMLDocument::class) => XMLDocument::createEmpty(),
            default => new DOMDocument(encoding: 'UTF-8'),
        };
    }

    /**
     * @param array<string> $header
     */
    public static function supportsHeader(array $header): bool
    {
        $document = self::newXmlDocument(XMLDocument::class);
        foreach ($header as $header_value) {
            try {
                $document->createElement($header_value);
            } catch (Throwable) {
                return false;
            }
        }

        return [] !== $header;
    }

    public function __construct()
    {
    }

    /**
     * XML root element setter.
     *
     * @throws DOMException
     */
    public function rootElement(string $node_name): self
    {
        $clone = clone $this;
        $clone->root_name = (string) $this->filterElementName($node_name);

        return $clone;
    }

    /**
     * XML Record element setter.
     *
     * @throws DOMException
     */
    public function recordElement(string $node_name, string $record_offset_attribute_name = ''): self
    {
        $clone = clone $this;
        $clone->record_name = (string) $this->filterElementName($node_name);
        $clone->offset_attr = $this->filterAttributeName($record_offset_attribute_name);

        return $clone;
    }

    /**
     * XML Field element setter.
     *
     * @throws DOMException
     */
    public function fieldElement(?string $node_name, string $fieldname_attribute_name = ''): self
    {
        $clone = clone $this;
        $clone->field_name = $this->filterElementName($node_name);
        $clone->column_attr = $this->filterAttributeName($fieldname_attribute_name);

        return $clone;
    }

    /**
     * Set a callback to format each item before json encode.
     *
     * @param ?callable(array, array-key): array $formatter
     */
    public function formatter(?callable $formatter): self
    {
        $clone = clone $this;
        $clone->formatter = ($formatter instanceof Closure || null === $formatter) ? $formatter : $formatter(...);

        return $clone;
    }

    /**
     * Sends and makes the XML structure downloadable via HTTP.
     *.
     * Returns the number of characters read from the handle and passed through to the output.
     *
     * @throws Exception
     */
    public function download(TabularDataProvider|TabularData|iterable $records, ?string $filename = null, string $encoding = 'utf-8', bool $formatOutput = false): int|false
    {
        $document = self::newXmlDocument(XMLDocument::class);
        $document->appendChild($this->import($records, $document));
        $document->formatOutput = $formatOutput;
        if ($document instanceof DOMDocument) {
            $document->encoding = strtoupper($encoding);
        } else {
            $document->charset = $encoding;
        }

        if (null !== $filename) {
            HttpHeaders::forFileDownload($filename, 'application/xml; charset='.strtolower($encoding));
        }

        if ($document instanceof DOMDocument) {
            return $document->save('php://output');
        }

        return $document->saveXmlFile('php://output');
    }

    /**
     * Creates a new DOMElement related to the given DOMDocument.
     *
     * **DOES NOT** attach to the DOMDocument
     *
     * @return ($doc is DOMDocument ? DOMElement : Element)
     */
    public function import(TabularDataProvider|TabularData|iterable $records, DOMDocument|XMLDocument $doc): DOMElement|Element
    {
        if ($records instanceof TabularDataProvider) {
            $records = $records->getTabularData();
        }

        if ($records instanceof TabularData) {
            $records = $records->getRecords();
        }

        if (null !== $this->formatter) {
            $records = MapIterator::fromIterable($records, $this->formatter);
        }

        $root = $doc->createElement($this->root_name);
        false !== $root || throw new DOMException('The record could not be created.');
        /**
         * @var int|string $offset
         * @var array<scalar|Stringable|null> $record
         */
        foreach ($records as $offset => $record) {
            $root->appendChild($this->recordToElement($doc, $record, $offset));
        }

        return $root;
    }

    /**
     * Converts a CSV record into a DOMElement and
     * adds its offset as DOMElement attribute.
     *
     * @param array<scalar|Stringable|null> $record
     *
     * @return ($document is DOMDocument ? DOMElement : Element)
     */
    protected function recordToElement(DOMDocument|XMLDocument $document, array $record, int|string $offset): DOMElement|Element
    {
        $node = $document->createElement($this->record_name);
        false !== $node || throw new DOMException('The record could not be created.');
        foreach ($record as $node_name => $value) {
            $node->appendChild($this->fieldToElement($document, (string) $value, $node_name));
        }

        if ('' !== $this->offset_attr) {
            $node->setAttribute($this->offset_attr, self::filterInvalidXmlCharacters((string) $offset));
        }

        return $node;
    }

    /**
     * Converts Cell to Item.
     *
     * Converts the CSV item into a DOMElement and adds the item offset
     * as attribute to the returned DOMElement
     *
     * @return ($document is DOMDocument ? DOMElement : Element)
     */
    protected function fieldToElement(DOMDocument|XMLDocument $document, string $value, int|string $node_name): DOMElement|Element
    {
        $node_name = (string) $node_name;
        $item = $document->createElement($this->field_name ?? $node_name);
        false !== $item || throw new DOMException('Unable to create the '.($this->field_name ?? $node_name).' element.');
        $item->appendChild($document->createTextNode(self::filterInvalidXmlCharacters($value)));

        if ('' !== $this->column_attr) {
            $item->setAttribute($this->column_attr, self::filterInvalidXmlCharacters($node_name));
        }

        return $item;
    }

    /**
     * Removes characters that are not allowed in an XML 1.0 document.
     *
     * CSV data may contain control characters (for instance "\x01", "\x0B" or
     * "\x0C") or the non-characters U+FFFE and U+FFFF. The DOM API accepts
     * them in text nodes and attribute values, but the serialized document
     * can not be parsed back, so they are stripped instead of silently
     * producing invalid XML.
     *
     * @see https://www.w3.org/TR/xml/#charsets
     */
    private static function filterInvalidXmlCharacters(string $value): string
    {
        return (string) preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]|\xEF\xBF[\xBE\xBF]/', '', $value);
    }

    /**
     * Apply the callback if the given "condition" is (or resolves to) true.
     *
     * @param (callable($this): bool)|bool $condition
     * @param callable($this): (self|null) $onSuccess
     * @param ?callable($this): (self|null) $onFail
     */
    public function when(callable|bool $condition, callable $onSuccess, ?callable $onFail = null): self
    {
        if (!is_bool($condition)) {
            $condition = $condition($this);
        }

        return match (true) {
            $condition => $onSuccess($this),
            null !== $onFail => $onFail($this),
            default => $this,
        } ?? $this;
    }

    /**
     * Filters XML element name.
     *
     * @throws DOMException If the Element name is invalid
     */
    protected function filterElementName(?string $value): ?string
    {
        if (null === $value) {
            return null;
        }

        $element = self::newXmlDocument(XMLDocument::class)->createElement($value);

        return false !== $element ? $element->tagName : throw new DOMException('The element could not be resolved.');
    }

    /**
     * Filters XML attribute name.
     *
     * @param string $value Element name
     *
     * @throws DOMException If the Element attribute name is invalid
     */
    protected function filterAttributeName(string $value): string
    {
        if ('' === $value) {
            return $value;
        }

        $element = self::newXmlDocument(XMLDocument::class)->createElement('foo');
        $element->setAttribute($value, 'foo');

        return $value;
    }

    /**
     * DEPRECATION WARNING! This method will be removed in the next major point release.
     *
     * @see XMLConverter::import()
     * @deprecated Since version 9.22.0, use League\Csv\XMLConverter::impoprt()
     * @codeCoverageIgnore
     *
     * Converts a Record collection into a DOMDocument.
     */
    #[Deprecated(message:'use League\Csv\XMLConverter::import()', since:'league/csv:9.22.0')]
    public function convert(TabularDataProvider|TabularData|iterable $records): DOMDocument
    {
        $document = new DOMDocument(encoding: 'UTF-8');
        $document->appendChild($this->import($records, $document));

        return $document;
    }

    /**
     * DEPRECATION WARNING! This method will be removed in the next major point release.
     *
     * @see XMLConverter::__construct()
     * @deprecated Since version 9.22.0, use League\Csv\XMLConverter::__construct()
     * @codeCoverageIgnore
     *
     * Returns an new instance.
     */
    #[Deprecated(message:'use League\Csv\XMLConverter::__construct()', since:'league/csv:9.22.0')]
    public static function create(): self
    {
        return new self();
    }
}
