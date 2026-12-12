---
layout: default
title: CSV document output
description: Printing, Storing or downloading CSV document once they have been loaded by the package
---

# CSV document output

Once your CSV document is loaded, you can print or enable downloading it using the methods below.

The output methods **are affected by** [the output BOM sequence](/9.0/connections/bom/) and/or the supplied [PHP stream filters](/9.0/connections/filters/).

<p class="message-info">Even though you can use the following methods with the <code>League\Csv\Writer</code> object.
It is recommended to do so with the <code>League\Csv\Reader</code> class to avoid losing the file cursor position
and getting unexpected results when inserting new data.</p>

## Printing the document

Returns the string representation of the CSV document.

```php
public AbstractCsv::toString(): string
public AbstractCsv::getContent(): string
public AbstractCsv::__toString(): string
```

<p class="message-notice">The <code>toString</code> method is added in version <code>9.7.0</code> and replaces the <code>getContent</code> method which is <strong>deprecated</strong>.</p>
<p class="message-notice">The <code>getContent</code> method is added in version <code>9.1.0</code> and replaces the <code>__toString</code> method which is <strong>deprecated</strong>.</p>

Use the `toString` method to return the full CSV content.

```php
use League\Csv\Reader;

$reader = Reader::from('/path/to/my/file.csv', 'r');
echo $reader->toString();
```

### Exceptions and Errors

If the CSV document is not seekable a `Exception` or a `RuntimeException` may be thrown when using `toString`.
A `Fatal Error` will be trigger when using the `__toString` method.

#### Using the `toString` method

```php
use League\Csv\Writer;

$csv = Writer::from(new SplFileObject('php://output', 'w'));
$csv->insertOne(['foo', 'bar']);
echo $csv->toString();
//throws a RuntimeException because the SplFileObject is not seekable
```

#### Using the `__toString` or `getContent` methods

```php
use League\Csv\Writer;

$csv = Writer::from(new SplFileObject('php://output', 'w'));
$csv->insertOne(['foo', 'bar']);
echo $csv;
echo $csv->getContent();
//throws a Fatal Error because no exception can be thrown by the __toString method
```

<p class="message-warning">The <code>__toString</code> method is deprecated in version <code>9.1.0</code> and will be removed in the next major version.</p>

## Outputting the document

```php
public AbstractCsv::chunk(int $length): Generator
```

The `AbstractCsv::chunk` method takes a single `$length` parameter specifying the number of bytes to read from the CSV document and returns a `Generator` to ease outputting large CSV files.

<p class="message-warning">If the <code>$length</code> parameter is not a positive integer an <code>OutOfRangeException</code> will be thrown.</p>

```php
use League\Csv\Reader;

$reader = Reader::fromPath('/path/to/huge/file.csv', 'r');
foreach ($reader->chunk(1024) as $chunk) {
    echo $chunk;
}
```

### Processing complete records in batches

`chunk()` reads a number of bytes at a time. A chunk can end inside a quoted field, even just after a line break
within that field. With the [sample CSV containing a quoted multiline field][multiline-sample], `chunk(115)`
ends the first chunk after the line break within the `Notes` field of request `ML-102`. The next chunk starts
with `Follow up tomorrow`, the rest of that note.

Use [`chunkBy()`](/9.0/reader/tabular-data-reader/#chunkby) when the next step needs complete CSV records.
Download the sample as `csv-notes-multiline.csv` to run this example.

```php
use League\Csv\Reader;

$reader = Reader::fromPath('csv-notes-multiline.csv')->setEscape('')->setHeaderOffset(0);
foreach ($reader->chunkBy(2) as $batch) {
    echo implode(', ', [...$batch->fetchColumn('Request ID')]), PHP_EOL;
}

// ML-101, ML-102
// ML-103
```

Each batch contains complete parsed records, including the line break in the note for `ML-102`.

[multiline-sample]: https://spreadsheettoapp.ai/examples/csv-notes-multiline.csv

## Downloading the document

<p class="message-warning">Starting with version <code>9.18.0</code>, the <code>download()</code> method replaces the deprecated <code>output()</code> method.</p>

To make your CSV document downloadable, use the `download()` method. It sends the document's contents directly to the output buffer, allowing the browser to handle the response as a file download.

```php
public AbstractCsv::download(?string $filename = null, int $chunk_size = 8192): int
```

The method returns the number of bytes read from the document and written to the output stream.

The `download()` method accepts two optional arguments:

- `$filename`: An optional filename for the downloaded document. When a non-empty filename is provided, the appropriate HTTP headers are automatically generated. When `null` or an empty string is provided, no download headers are generated.
- `$chunk_size`: The number of bytes read from the document in each iteration when streaming its contents. Defaults to `8192`.

### Default usage

```php
use League\Csv\Reader;

header('Content-Type: text/csv; charset=UTF-8');
header('Content-Description: File Transfer');
header('Content-Disposition: attachment; filename="name-for-your-file.csv"');

$reader = Reader::from('/path/to/my/file.csv', 'r');
$reader->download();
die;
```

### Adding the filename

```php
use League\Csv\Reader;

$reader = Reader::from('file.csv');
$reader->download(filename: 'name-for-your-file.csv');
die;
```

<p class="message-notice">Since <code>download()</code> writes directly to the output buffer, terminate your script immediately after calling it to prevent additional output from being appended to the downloaded document. Do not return the method's return value as the response body.</p>

### Downloading in chunk

```php
use League\Csv\Reader;

$reader = Reader::from('file.csv');
$reader->download('name-for-your-file.csv', chunk_size: 1024);
die;
```

In this example, the document is streamed in chunks of 1024 bytes.

## Using a Response object

To avoid breaking the flow of your application (Symfony, Laravel, PSR-7, etc),
you should create a Response object when applicable in your framework.
The actual implementation will differ per framework, but you should
generally not output headers directly.

```php
use League\Csv\Reader;

$reader = Reader::from('/path/to/my/file.csv', 'r');
return new Response($reader->toString(), 200, [
    'Content-Encoding' => 'none',
    'Content-Type' => 'text/csv; charset=UTF-8',
    'Content-Disposition' => 'attachment; filename="name-for-your-file.csv"',
    'Content-Description' => 'File Transfer',
]);
```

In some cases you can also use a Streaming Response for larger files.
The following example uses Symfony's [StreamedResponse](https://symfony.com/doc/current/components/http_foundation.html#streaming-a-response) object.

<p class="message-notice"><i>Be sure to adapt the following code to your own framework/situation. The following code is given as an example without warranty of it working out of the box.</i></p>

```php
use League\Csv\Writer;
use Symfony\Component\HttpFoundation\ResponseHeaderBag;
use Symfony\Component\HttpFoundation\StreamedResponse;

//we generate the CSV using the Writer object
//$dbh is a PDO object
$stmt = $dbh->prepare("SELECT * FROM users");
$stmt->setFetchMode(PDO::FETCH_ASSOC);
$stmt->execute();
$csv = Writer::from('php://temp', 'r+');
$csv->insertAll($stmt);

//we create a callable to output the CSV in chunks
//with Symfony StreamResponse you can flush the body content if necessary
//see Symfony documentation for more information
$flush_threshold = 1000; //the flush value should depend on your CSV size.
$content_callback = function () use ($csv, $flush_threshold) {
    foreach ($csv->chunk(1024) as $offset => $chunk) {
        echo $chunk;
        if ($offset % $flush_threshold === 0) {
            flush();
        }
    }
};

//we send the CSV using Symfony StreamedResponse
$response = new StreamedResponse();
$response->headers->set('Content-Encoding', 'none');
$response->headers->set('Content-Type', 'text/csv; charset=UTF-8');

$disposition = $response->headers->makeDisposition(
    ResponseHeaderBag::DISPOSITION_ATTACHMENT,
    'name-for-your-file.csv'
);

$response->headers->set('Content-Disposition', $disposition);
$response->headers->set('Content-Description', 'File Transfer');
$response->setCallback($content_callback);
$response->send();
```

### Notes

The output methods **can only be affected by**:

- the [library stream filtering mechanism](/9.0/connections/filtering/)
- the [BOM property](/9.0/connections/bom/)

No other method or property has an effect on them.
