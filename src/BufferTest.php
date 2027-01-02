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

use League\Csv\Buffer;
use League\Csv\CannotInsertRecord;
use League\Csv\InvalidArgument;
use League\Csv\Query\Constraint\Column;
use League\Csv\Query\Constraint\Offset;
use League\Csv\Reader;
use League\Csv\SyntaxError;
use League\Csv\Writer;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(Buffer::class)]
final class BufferTest extends TestCase
{
    #[Test]
    public function it_will_create_a_datable_with_a_header(): void
    {
        $header = ['date', 'temperature', 'place'];
        $buffer = new Buffer($header);
        $buffer->insert(
            ['2011-01-01', '1', 'Galway'],
            ['2011-01-02', '-1', 'Galway'],
            ['2011-01-03', '0', 'Galway'],
            ['2011-01-01', '6', 'Berkeley'],
            ['2011-01-02', '8', 'Berkeley'],
            ['2011-01-03', '5', 'Berkeley'],
        );

        self::assertSame($header, $buffer->getHeader());
        self::assertSame(
            ['date' => '2011-01-01', 'temperature' => '1', 'place' => 'Galway'],
            $buffer->nth(0)
        );
        self::assertSame(6, $buffer->recordCount());
        self::assertTrue($buffer->hasHeader());
        self::assertFalse($buffer->isEmpty());

        $weather = new readonly class (new DateTimeImmutable(), 6, 'Brussels') {
            public function __construct(
                public DateTimeImmutable $date,
                public int $temperature,
                public string $place,
            ) {
            }
        };

        $objStart = $buffer->nthAsObject(0, $weather::class);
        $objEnd = $buffer->nthAsObject($buffer->recordCount() - 1, $weather::class);
        $objFirst = $buffer->firstAsObject($weather::class);
        $objLast = $buffer->lastAsObject($weather::class);

        self::assertInstanceOf($weather::class, $objStart);
        self::assertInstanceOf($weather::class, $objFirst);
        self::assertInstanceOf($weather::class, $objLast);
        self::assertSame('2011-01-01', $objStart->date->format('Y-m-d'));
        self::assertEquals($objFirst, $objStart);
        self::assertEquals($objLast, $objEnd);
    }

    #[Test]
    public function it_will_create_a_datable_without_a_header(): void
    {
        $buffer = new Buffer();
        self::assertSame([], $buffer->last());
        self::assertSame([], $buffer->first());
        self::assertNull($buffer->nthAsObject(23, stdClass::class));

        $buffer->insert(
            ['2011-01-01', '1', 'Galway'],
            ['2011-01-02', '-1', 'Galway'],
            ['2011-01-03', '0', 'Galway'],
            ['2011-01-01', '6', 'Berkeley'],
            ['2011-01-02', '8', 'Berkeley'],
            ['2011-01-03', '5', 'Berkeley'],
        );

        self::assertSame([], $buffer->getHeader());
        self::assertFalse($buffer->hasHeader());
        self::assertFalse($buffer->isEmpty());
        self::assertSame(['2011-01-01', '1', 'Galway'], $buffer->nth(0));
        self::assertSame([], $buffer->nth(42));
        self::assertSame(6, $buffer->recordCount());

        $weather = new readonly class (new DateTimeImmutable(), 6, 'Brussels') {
            public function __construct(
                public DateTimeImmutable $date,
                public int $temperature,
                public string $place,
            ) {
            }
        };

        $obj = $buffer->firstAsObject($weather::class, ['date', 'temperature', 'place']);
        self::assertInstanceOf($weather::class, $obj);
        self::assertSame('2011-01-01', $obj->date->format('Y-m-d'));
        self::assertNull($buffer->nthAsObject(42, $weather::class, ['date', 'temperature', 'place']));

        $collection = $buffer->getRecordsAsObject($weather::class, ['date', 'temperature', 'place']);
        $collection = iterator_to_array($collection);
        self::assertInstanceOf($weather::class, $collection[0]);
        self::assertSame('2011-01-01', $collection[0]->date->format('Y-m-d'));

        $mappedCollection = $buffer->map(
            fn (array $item): object => new ($weather::class)(new DateTimeImmutable($item[0]), (int) $item[1], (string) $item[2])
        );

        $mappedCollection = iterator_to_array($mappedCollection);
        self::assertInstanceOf($weather::class, $mappedCollection[0]);
        self::assertSame('2011-01-01', $mappedCollection[0]->date->format('Y-m-d'));
    }

    #[Test]
    public function it_will_only_consider_header_content_and_not_the_record_keys_and_values_1(): void
    {
        $header = ['date', 'temperature'];
        $buffer = new Buffer($header);
        $buffer->insert(
            ['date' => '2011-01-01', 'temperature' => '1'],
            ['date' => '2011-01-02', 'temperature' => '-1'],
            ['date' => '2011-01-03', 'temperature' => '0'],
            ['date' => '2011-01-01', 'temperature' => '6'],
            ['date' => '2011-01-02', 'temperature' => '8'],
            ['date' => '2011-01-03', 'temperature' => '5'],
        );

        self::assertSame(['date' => '2011-01-01', 'temperature' => '1'], $buffer->nth(0));
        self::assertSame($header, $buffer->getHeader());
        self::assertSame(6, $buffer->recordCount());
        self::assertSame(['date' => '2011-01-03', 'temperature' => '5'], $buffer->last());
        self::assertSame(['date' => '2011-01-01', 'temperature' => '1'], $buffer->first());
    }

    #[Test]
    public function it_will_only_consider_header_content_and_not_the_record_keys_and_values_2(): void
    {
        $header = ['date', 'temperature', 'place'];
        $buffer = new Buffer($header);
        $buffer->insert(
            ['date' => '2011-01-01', 'temperature' => '1', 'place' => 'Berkeley'],
            ['date' => '2011-01-02', 'temperature' => '-1', 'place' => 'Berkeley'],
            ['date' => '2011-01-03', 'temperature' => '0', 'place' => 'Berkeley'],
            ['date' => '2011-01-01', 'temperature' => '6', 'place' => 'Berkeley'],
            ['date' => '2011-01-02', 'temperature' => '8', 'place' => 'Berkeley'],
            ['date' => '2011-01-03', 'temperature' => '5', 'place' => 'Berkeley'],
        );

        self::assertSame(['date' => '2011-01-01', 'temperature' => '1', 'place' => 'Berkeley'], $buffer->nth(0));
        self::assertSame($header, $buffer->getHeader());
        self::assertSame(6, $buffer->recordCount());
    }

    #[Test]
    public function it_will_return_no_rows_if_non_rows_are_supplied(): void
    {
        $emptyDataTable = new Buffer();
        self::assertFalse($emptyDataTable->hasHeader());
        self::assertTrue($emptyDataTable->isEmpty());
        self::assertSame([], $emptyDataTable->getHeader());
        self::assertSame(0, $emptyDataTable->recordCount());

        $header = ['foo', 'bar', 'baz'];
        $emptyDataTableWithHeader = new Buffer(header: $header);

        self::assertSame($header, $emptyDataTableWithHeader->getHeader());
        self::assertSame(0, $emptyDataTableWithHeader->recordCount());
    }

    #[Test]
    public function it_can_be_filled_by_inserting_new_records(): void
    {
        $header = ['date', 'temperature', 'place'];
        $buffer = new Buffer($header);
        self::assertSame(2, $buffer->insert(
            ['2011-01-01', '1', 'Galway'],
            ['date' => '2011-01-02', 'temperature' => '-1', 'place' => 'Berkeley'],
        ));

        self::assertSame($header, $buffer->getHeader());
        self::assertSame(2, $buffer->recordCount());
        self::assertSame(['date' => '2011-01-01', 'temperature' => '1', 'place' => 'Galway'], $buffer->nth(0));
    }

    #[Test]
    public function it_can_not_be_filled_by_inserting_new_invalid_list_due_to_missing_fields(): void
    {
        $header = ['date', 'temperature', 'place'];
        $buffer = new Buffer($header);

        $this->expectException(CannotInsertRecord::class);
        $buffer->insert(['2011-01-01', '1']);
    }

    #[Test]
    public function it_can_not_be_filled_by_inserting_new_invalid_record_with_missing_fields(): void
    {
        $header = ['date', 'temperature', 'place'];
        $buffer = new Buffer($header);

        $this->expectException(CannotInsertRecord::class);
        $buffer->insert(['date' => '2011-01-01', 'temperature' => '1']);
    }

    #[Test]
    public function it_can_not_be_filled_by_inserting_new_invalid_record_with_unknown_fields(): void
    {
        $header = ['date', 'temperature', 'place'];
        $buffer = new Buffer($header);

        $this->expectException(CannotInsertRecord::class);
        $buffer->insert(['date' => '2011-01-01', 'temperature' => '1', 'location' => 'Berkeley']);
    }

    #[Test]
    public function it_can_not_be_filled_by_inserting_new_invalid_record_with_extra_fields(): void
    {
        $header = ['date', 'temperature', 'place'];
        $buffer = new Buffer($header);

        $this->expectException(CannotInsertRecord::class);
        $buffer->insert(['date' => '2011-01-01', 'temperature' => '1', 'place' => 'Berkeley', 'origin' => 'station']);
    }

    #[Test]
    public function it_can_not_be_filled_by_inserting_new_invalid_record_with_mixed_fields(): void
    {
        $header = ['date', 'temperature', 'place'];
        $buffer = new Buffer($header);

        $this->expectException(CannotInsertRecord::class);
        $buffer->insert(['date' => '2011-01-01', '1', 'place' => 'Berkeley', 'origin' => 'station']);
    }

    #[Test]
    public function it_can_not_be_filled_by_inserting_new_invalid_record_on_buffer_without_header(): void
    {
        $buffer = new Buffer();
        $buffer->insert(['date' => '2011-01-01', 'temperature' => '1', 'place' => 'Berkeley', 'origin' => 'station']);

        self::assertSame(1, $buffer->recordCount());
        self::assertSame(['2011-01-01', '1', 'Berkeley', 'station'], $buffer->nth(0));
    }

    #[Test]
    public function it_accepts_reordered_numeric_names_and_null_values(): void
    {
        $buffer = new Buffer(['name', '01', '2025']);
        $buffer->insert([2025 => null, '01' => 'code', 'name' => 'Jane']);

        self::assertSame(['name' => 'Jane', '01' => 'code', 2025 => null], $buffer->first());
    }

    #[Test]
    public function it_rejects_an_entire_batch_if_a_record_has_an_unexpected_key(): void
    {
        $buffer = new Buffer(['name', '01']);
        $buffer->insert(['Jane', 'A']);

        $this->expectException(CannotInsertRecord::class);
        try {
            $buffer->insert(['name' => 'John', '01' => 'B'], ['name' => 'Ada', 1 => 'C']);
        } finally {
            self::assertSame([['name' => 'Jane', '01' => 'A']], [...$buffer->getRecords()]);
        }
    }

    #[Test]
    public function it_applies_formatters_in_order_before_validation(): void
    {
        $buffer = new Buffer(['name']);
        $buffer->addFormatter(fn (array $row): array => ['name' => 'Jane']);
        $buffer->addFormatter(fn (array $row): array => ['name' => 'Jane' === $row['name'] ? 'JANE' : '']);
        $buffer->addValidator(fn (array $row): bool => 'JANE' === $row['name'], 'ordered');

        self::assertSame(1, $buffer->insert(['name' => '']));
        self::assertSame(['name' => 'JANE'], $buffer->first());
    }

    #[Test]
    public function it_keeps_values_under_their_header_when_a_formatter_changes_the_field_order(): void
    {
        $buffer = new Buffer(['id', 'name']);
        $buffer->addFormatter(fn (array $row): array => ['name' => $row['name'], 'id' => trim($row['id'])]);

        $buffer->insert(['id' => ' 7 ', 'name' => 'ann']);
        self::assertSame(['id' => '7', 'name' => 'ann'], $buffer->first());

        $buffer->update(fn (array $row): bool => true, ['name' => 'bob']);
        self::assertSame(['id' => '7', 'name' => 'bob'], $buffer->first());
    }

    #[Test]
    public function it_can_be_filled_by_inserting_new_record_on_buffer_without_header(): void
    {
        $buffer = new Buffer();
        $buffer->insert(['2011-01-01', '1', 'Berkeley', 'station']);
        self::assertSame(1, $buffer->recordCount());
    }

    #[Test]
    public function it_can_be_updated_by_replacing_or_removing_records_using_its_offset(): void
    {
        $header = ['date', 'temperature', 'place'];
        $buffer = new Buffer($header);
        $buffer->insert(
            ['date' => '2011-01-01', 'temperature' => '1', 'place' => 'Berkeley'],
            ['date' => '2011-01-02', 'temperature' => '-1', 'place' => 'Berkeley'],
            ['date' => '2011-01-03', 'temperature' => '0', 'place' => 'Berkeley'],
        );
        $buffer->insert(
            ['date' => '2011-01-01', 'temperature' => '6', 'place' => 'Galway'],
            ['date' => '2011-01-02', 'temperature' => '8', 'place' => 'Galway'],
            ['date' => '2011-01-03', 'temperature' => '5', 'place' => 'Galway'],
        );

        self::assertSame(1, $buffer->update(fn (array $row, int $offset): bool => 0 === $offset, ['date' => '2025-02-08', 'temperature' => '3']));
        self::assertSame(2, $buffer->delete(fn (array $row, int $offset): bool => in_array($offset, [4, 5, 4], true)));

        self::assertSame($header, $buffer->getHeader());
        self::assertSame(4, $buffer->recordCount());
        self::assertSame(['date' => '2025-02-08', 'temperature' => '3', 'place' => 'Berkeley'], $buffer->nth(0));
    }

    #[Test]
    public function it_returns_records_by_positional_offset_after_a_middle_record_is_deleted(): void
    {
        $buffer = new Buffer(['id', 'name']);
        $buffer->insert(['1', 'a'], ['2', 'b'], ['3', 'c'], ['4', 'd'], ['5', 'e']);

        // Delete the second record (id = 2), which leaves a gap in the row keys.
        self::assertSame(1, $buffer->delete(fn (array $row): bool => '2' === $row['id']));
        self::assertSame(4, $buffer->recordCount());

        // nth() is positional and must stay consistent with getRecords().
        self::assertSame(['id' => '1', 'name' => 'a'], $buffer->nth(0));
        self::assertSame(['id' => '3', 'name' => 'c'], $buffer->nth(1));
        self::assertSame(['id' => '4', 'name' => 'd'], $buffer->nth(2));
        self::assertSame(['id' => '5', 'name' => 'e'], $buffer->nth(3));
        self::assertSame([], $buffer->nth(4));
    }

    #[Test]
    public function it_can_not_insert_invalid_records(): void
    {
        $header = ['date', 'temperature', 'place'];
        $buffer = new Buffer($header);

        $this->expectException(CannotInsertRecord::class);

        $buffer->insert(['foo' => 'bar']);
    }

    #[Test]
    public function it_can_not_insert_without_records(): void
    {
        $header = ['date', 'temperature', 'place'];
        $buffer = new Buffer($header);

        $this->expectException(CannotInsertRecord::class);
        $buffer->insert();
    }

    #[Test]
    public function it_can_not_unshift_invalid_records(): void
    {
        $header = ['date', 'temperature', 'place'];
        $buffer = new Buffer($header);

        $this->expectException(CannotInsertRecord::class);

        $buffer->insert(['foo' => 'bar']);
    }

    #[Test]
    public function it_can_be_used_with_sqlite3(): void
    {
        $db = new SQLite3('');
        $tableCreateQuery = <<<SQL
        CREATE TABLE IF NOT EXISTS users (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            name TEXT NOT NULL,
            email TEXT NOT NULL UNIQUE
        );
SQL;
        $db->exec($tableCreateQuery);
        $seedData = [
            ['name' => 'Ronnie', 'email' => 'ronnie@example.com'],
            ['name' => 'Bobby', 'email' => 'bobby@example.com'],
            ['name' => 'Ricky', 'email' => 'ricky@example.com'],
            ['name' => 'Mike', 'email' => 'mike@example.com'],
            ['name' => 'Ralph', 'email' => 'ralph@example.com'],
            ['name' => 'Johnny', 'email' => 'johnny@example.com'],
        ];

        $stmt = $db->prepare('INSERT INTO users (name, email) VALUES (:name, :email)');
        if (!$stmt instanceof SQLite3Stmt) {
            throw new SQLite3Exception('Unable to prepare statement');
        }

        foreach ($seedData as $data) {
            $stmt->bindValue(':name', $data['name']);
            $stmt->bindValue(':email', $data['email']);
            $stmt->execute();
        }

        /** @var SQLite3Stmt $stmt */
        $stmt = $db->prepare('SELECT * FROM users');
        /** @var SQLite3Result $result */
        $result = $stmt->execute();
        $tabularData = Buffer::from($result);

        self::assertSame(['id', 'name', 'email'], $tabularData->getHeader());
        self::assertSame(6, $tabularData->recordCount());
        self::assertSame(
            [1, 'Ronnie', 'ronnie@example.com'],
            Buffer::from($tabularData, Buffer::EXCLUDE_HEADER)->nth(0)
        );
    }

    #[Test]
    public function it_can_be_used_with_sqlite3_and_strip_header(): void
    {
        $db = new SQLite3('');
        $tableCreateQuery = <<<SQL
        CREATE TABLE IF NOT EXISTS users (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            name TEXT NOT NULL,
            email TEXT NOT NULL UNIQUE
        );
SQL;
        $db->exec($tableCreateQuery);
        $seedData = [
            ['name' => 'Ronnie', 'email' => 'ronnie@example.com'],
            ['name' => 'Bobby', 'email' => 'bobby@example.com'],
            ['name' => 'Ricky', 'email' => 'ricky@example.com'],
            ['name' => 'Mike', 'email' => 'mike@example.com'],
            ['name' => 'Ralph', 'email' => 'ralph@example.com'],
            ['name' => 'Johnny', 'email' => 'johnny@example.com'],
        ];

        $stmt = $db->prepare('INSERT INTO users (name, email) VALUES (:name, :email)');
        if (!$stmt instanceof SQLite3Stmt) {
            throw new SQLite3Exception('Unable to prepare statement');
        }

        foreach ($seedData as $data) {
            $stmt->bindValue(':name', $data['name']);
            $stmt->bindValue(':email', $data['email']);
            $stmt->execute();
        }

        /** @var SQLite3Stmt $stmt */
        $stmt = $db->prepare('SELECT * FROM users');
        /** @var SQLite3Result $result */
        $result = $stmt->execute();
        $tabularData = Buffer::from($result, Buffer::EXCLUDE_HEADER);

        self::assertSame([], $tabularData->getHeader());
        self::assertSame(6, $tabularData->recordCount());
        self::assertSame(
            [1, 'Ronnie', 'ronnie@example.com'],
            Buffer::from($tabularData)->nth(0)
        );
    }

    #[Test]
    public function it_can_be_used_with_pdo(): void
    {
        $connection = new PDO('sqlite::memory:');
        $tableCreateQuery = <<<SQL
    CREATE TABLE IF NOT EXISTS users (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        name TEXT NOT NULL,
        email TEXT NOT NULL UNIQUE
    );
SQL;
        $connection->exec($tableCreateQuery);
        $seedData = [
            ['name' => 'Ronnie', 'email' => 'ronnie@example.com'],
            ['name' => 'Bobby', 'email' => 'bobby@example.com'],
            ['name' => 'Ricky', 'email' => 'ricky@example.com'],
            ['name' => 'Mike', 'email' => 'mike@example.com'],
            ['name' => 'Ralph', 'email' => 'ralph@example.com'],
            ['name' => 'Johnny', 'email' => 'johnny@example.com'],
        ];

        $stmt = $connection->prepare('INSERT INTO users (name, email) VALUES (:name, :email)');
        foreach ($seedData as $data) {
            $stmt->bindValue(':name', $data['name']);
            $stmt->bindValue(':email', $data['email']);
            $stmt->execute();
        }

        $stmt = $connection->prepare('SELECT * FROM users');
        $stmt->execute();
        $tabularData = Buffer::from($stmt);

        self::assertSame(['id', 'name', 'email'], $tabularData->getHeader());
        self::assertSame(6, $tabularData->recordCount());
        self::assertSame(['id' => 1, 'name' => 'Ronnie', 'email' => 'ronnie@example.com'], $tabularData->nth(0));
    }

    #[Test]
    public function it_can_be_used_with_pdo_without_storing_the_header(): void
    {
        $connection = new PDO('sqlite::memory:');
        $tableCreateQuery = <<<SQL
    CREATE TABLE IF NOT EXISTS users (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        name TEXT NOT NULL,
        email TEXT NOT NULL UNIQUE
    );
SQL;
        $connection->exec($tableCreateQuery);
        $seedData = [
            ['name' => 'Ronnie', 'email' => 'ronnie@example.com'],
            ['name' => 'Bobby', 'email' => 'bobby@example.com'],
            ['name' => 'Ricky', 'email' => 'ricky@example.com'],
            ['name' => 'Mike', 'email' => 'mike@example.com'],
            ['name' => 'Ralph', 'email' => 'ralph@example.com'],
            ['name' => 'Johnny', 'email' => 'johnny@example.com'],
        ];

        $stmt = $connection->prepare('INSERT INTO users (name, email) VALUES (:name, :email)');
        foreach ($seedData as $data) {
            $stmt->bindValue(':name', $data['name']);
            $stmt->bindValue(':email', $data['email']);
            $stmt->execute();
        }

        $stmt = $connection->prepare('SELECT * FROM users');
        $stmt->execute();
        $tabularData = Buffer::from($stmt, Buffer::EXCLUDE_HEADER);

        self::assertSame([], $tabularData->getHeader());
        self::assertSame(6, $tabularData->recordCount());
        self::assertSame([1, 'Ronnie', 'ronnie@example.com'], $tabularData->nth(0));
    }

    #[Test]
    public function it_implements_array_access_getter_methods_with_header(): void
    {
        $buffer = new Buffer(['date', 'temperature', 'place']);
        $buffer->insert(
            ['date' => '2011-01-01', 'temperature' => '1', 'place' => null],
            ['date' => '2011-01-02', 'temperature' => '-1', 'place' => 'Berkeley'],
            ['date' => '2011-01-03', 'temperature' => '0', 'place' => 'Berkeley'],
            ['date' => '2011-01-01', 'temperature' => '6', 'place' => 'Galway'],
            ['date' => '2011-01-02', 'temperature' => '8', 'place' => 'Galway'],
            ['date' => '2011-01-03', 'temperature' => '5', 'place' => 'Galway'],
        );

        self::assertSame(['date' => '2011-01-01', 'temperature' => '1', 'place' => null], $buffer->nth(0));
        self::assertNotEmpty($buffer->nth(5));
        self::assertEmpty($buffer->nth(42));
    }

    #[Test]
    public function it_throws_an_exception_on_negative_offset(): void
    {
        $buffer = new Buffer(['date', 'temperature', 'place']);
        $this->expectException(InvalidArgument::class);

        $buffer->nth(-1); /* @phpstan-ignore-line */
    }

    #[Test]
    public function it_returns_an_empty_array_if_no_record_is_present(): void
    {
        $buffer = new Buffer(['date', 'temperature', 'place']);

        self::assertSame([], $buffer->nth(0));
        self::assertSame([], $buffer->nth(42));
    }

    #[Test]
    public function it_implements_array_access_getter_methods_without_header(): void
    {
        $buffer = new Buffer();
        $buffer->insert(
            ['2011-01-01', '1'],
            ['2011-01-02', '-1'],
            ['2011-01-03', '0'],
            ['2011-01-01', '6'],
            ['2011-01-02', '8'],
            ['2011-01-03', '5'],
        );

        self::assertSame(['2011-01-01', '1'], $buffer->nth(0));
        self::assertNotEmpty($buffer->nth(5));
        self::assertEmpty($buffer->nth(42));
    }

    #[Test]
    public function it_can_update_the_buffer_using_a_record_as_a_list(): void
    {
        $buffer = new Buffer(['date', 'temperature', 'place']);
        $buffer->insert(
            ['date' => '2011-01-01', 'temperature' => '1', 'place' => 'Galway'],
            ['date' => '2011-01-02', 'temperature' => '-1', 'place' => 'Berkeley'],
            ['date' => '2011-01-03', 'temperature' => '0', 'place' => 'Galway'],
            ['date' => '2011-01-01', 'temperature' => '6', 'place' => 'Berkeley'],
            ['date' => '2011-01-02', 'temperature' => '8', 'place' => 'Galway'],
            ['date' => '2011-01-03', 'temperature' => '5', 'place' => 'Berkeley'],
        );

        self::assertSame(0, $buffer->update(Offset::filterOn('=', 42), ['2011-01-01', '1', 'bujumbura']));
        self::assertSame(1, $buffer->update(Offset::filterOn('=', 0), ['2011-01-01', '1', 'bujumbura']));
        self::assertSame(['date' => '2011-01-01', 'temperature' => '1', 'place' => 'bujumbura'], $buffer->nth(0));
    }

    #[Test]
    public function it_can_update_the_buffer_using_a_record_as_a_list_on_a_buffer_without_header(): void
    {
        $buffer = new Buffer();
        $buffer->insert(
            ['2011-01-01', '1', 'Galway'],
            ['2011-01-02', '-1', 'Berkeley'],
            ['2011-01-03', '0', 'Galway'],
            ['2011-01-01', '6', 'Berkeley'],
            ['2011-01-02', '8', 'Galway'],
            ['2011-01-03', '5', 'Berkeley'],
        );

        self::assertSame(0, $buffer->update(Offset::filterOn('=', 42), ['2011-01-01', '1', 'bujumbura']));
        self::assertSame(1, $buffer->update(Offset::filterOn('=', 0), [2 => 'bujumbura']));
        self::assertSame(['2011-01-01', '1', 'bujumbura'], $buffer->nth(0));
    }

    #[Test]
    public function it_can_insert_records_with_numeric_field_names(): void
    {
        $reader = Reader::fromString("name,2024,2025\njohn,1,2\njane,3,4");
        $reader->setHeaderOffset(0);

        $buffer = new Buffer(['name', '2024', '2025']);
        $buffer->insert(...$reader);
        $buffer->insert(['2025' => '6', 'name' => 'jack', '2024' => '5']);

        self::assertSame([
            ['name' => 'john', '2024' => '1', '2025' => '2'],
            ['name' => 'jane', '2024' => '3', '2025' => '4'],
            ['name' => 'jack', '2024' => '5', '2025' => '6'],
        ], [...$buffer->getRecords()]);
    }

    #[Test]
    public function it_preserves_column_order_when_extending_headerless_rows(): void
    {
        $buffer = new Buffer();
        $buffer->insert(['INV-1'], ['INV-2', 'USD', '50']);

        self::assertSame(2, $buffer->update(fn (array $row): bool => true, [2 => '100', 1 => 'EUR']));
        self::assertSame([
            ['INV-1', 'EUR', '100'],
            ['INV-2', 'EUR', '100'],
        ], [...$buffer->getRecords()]);
    }

    #[Test]
    public function it_can_update_the_buffer_using_the_field_offsets_on_a_buffer_with_header(): void
    {
        $buffer = new Buffer(['date', 'temperature', 'place']);
        $buffer->insert(
            ['2011-01-01', '1', 'Galway'],
            ['2011-01-02', '-1', 'Berkeley'],
            ['2011-01-03', '0', 'Galway'],
        );

        self::assertSame(1, $buffer->update(Offset::filterOn('=', 0), [2 => 'bujumbura']));
        self::assertSame(1, $buffer->update(Offset::filterOn('=', 1), [2 => 'bujumbura', 0 => '2025-02-08']));
        self::assertSame(1, $buffer->update(Offset::filterOn('=', 2), ['2025-02-08']));
        self::assertSame([
            ['date' => '2011-01-01', 'temperature' => '1', 'place' => 'bujumbura'],
            ['date' => '2025-02-08', 'temperature' => '-1', 'place' => 'bujumbura'],
            ['date' => '2025-02-08', 'temperature' => '0', 'place' => 'Galway'],
        ], [...$buffer->getRecords()]);
    }

    #[Test]
    public function it_can_update_the_buffer_using_numeric_field_names(): void
    {
        $buffer = new Buffer(['name', '2024', '2025']);
        $buffer->insert(['john', '1', '2']);

        self::assertSame(1, $buffer->update(Offset::filterOn('=', 0), ['name' => 'jane', '2025' => '3']));
        self::assertSame(['name' => 'jane', '2024' => '1', '2025' => '3'], $buffer->first());
    }

    #[Test]
    public function it_fails_to_update_the_buffer_using_an_unknown_field_offset(): void
    {
        $buffer = new Buffer(['date', 'temperature', 'place']);
        $buffer->insert(['2011-01-01', '1', 'Galway']);

        $this->expectException(CannotInsertRecord::class);

        $buffer->update(Offset::filterOn('=', 0), [3 => 'bujumbura']);
    }

    #[Test]
    public function it_updates_matching_records_at_their_original_offsets(): void
    {
        $buffer = new Buffer(['id', 'status']);
        $buffer->insert([10, 'new'], [20, 'new'], [30, 'new']);
        $buffer->delete(Offset::filterOn('=', 1));
        $buffer->addFormatter(fn (array $row): array => ['id' => $row['id'], 'status' => strtoupper($row['status'])]);

        $count = $buffer->update(fn (array $row, int $offset): bool => 2 === $offset && 30 === $row['id'], ['status' => 'paid']);

        self::assertSame(1, $count);
        self::assertSame([
            0 => ['id' => 10, 'status' => 'new'],
            2 => ['id' => 30, 'status' => 'PAID'],
        ], iterator_to_array($buffer->getRecords()));
    }

    #[Test]
    public function it_keeps_completed_updates_when_a_later_record_fails_validation(): void
    {
        $buffer = new Buffer();
        $buffer->insert([1, 'new'], [2, 'new'], [3, 'new']);
        $buffer->addValidator(fn (array $row): bool => 2 !== $row[0], 'id');

        $this->expectException(CannotInsertRecord::class);
        try {
            $buffer->update(fn (array $row): bool => true, [1 => 'paid']);
        } finally {
            self::assertSame([[1, 'paid'], [2, 'new'], [3, 'new']], iterator_to_array($buffer->getRecords()));
        }
    }

    #[Test]
    public function it_does_not_visit_rows_appended_during_deletion(): void
    {
        $buffer = new Buffer();
        $buffer->insert([1], [2]);
        $count = $buffer->delete(function (array $row) use ($buffer): bool {
            if (1 === $row[0]) {
                $buffer->insert([3]);
            }

            return true;
        });

        self::assertSame(2, $count);
        self::assertSame([2 => [3]], iterator_to_array($buffer->getRecords()));
    }

    #[Test]
    public function it_can_delete_the_buffer_records_using_a_closure(): void
    {
        $buffer = new Buffer(['date', 'temperature', 'place']);
        $buffer->insert(
            ['date' => '2011-01-01', 'temperature' => '1', 'place' => 'Berkeley'],
            ['date' => '2011-01-02', 'temperature' => '-1', 'place' => 'Galway'],
            ['date' => '2011-01-03', 'temperature' => '0', 'place' => 'Berkeley'],
            ['date' => '2011-01-01', 'temperature' => '6', 'place' => 'Galway'],
            ['date' => '2011-01-02', 'temperature' => '8', 'place' => 'Berkeley'],
            ['date' => '2011-01-03', 'temperature' => '5', 'place' => 'Galway'],
        );

        self::assertSame(3, $buffer->delete(fn (array $record, int $offset): bool => 0 === $offset % 2));
        self::assertSame(3, $buffer->recordCount());
    }

    #[Test]
    public function it_skips_missing_fields_but_keeps_nulls_without_a_header(): void
    {
        $buffer = new Buffer();
        $buffer->insert(['a'], ['b', null], ['c', ''], ['d', 0]);

        self::assertSame([1 => null, 2 => '', 3 => 0], iterator_to_array($buffer->fetchColumn(1)));
    }

    #[Test]
    public function it_preserves_offsets_and_missing_fields_when_fetching_a_numeric_column_name(): void
    {
        $reader = Reader::fromString("id,2025\na,1\nb\nc,0")->setHeaderOffset(0);
        $buffer = Buffer::from($reader);
        $buffer->delete(fn (array $row): bool => 'a' === $row['id']);
        $column = $buffer->fetchColumn('2025');
        $expected = [2 => null, 3 => '0'];

        self::assertSame($expected, iterator_to_array($column));
        self::assertSame($expected, iterator_to_array($column));
        self::assertSame($expected, iterator_to_array($buffer->fetchColumn(1)));
    }

    #[Test]
    public function it_can_return_a_column_by_name(): void
    {
        $buffer = new Buffer(['date', 'temperature', 'place']);
        $buffer->insert(
            ['date' => '2011-01-01', 'temperature' => '1', 'place' => 'Berkeley'],
            ['date' => '2011-01-02', 'temperature' => '-1', 'place' => 'Galway'],
            ['date' => '2011-01-03', 'temperature' => '0', 'place' => 'Galway'],
            ['date' => '2011-01-01', 'temperature' => '6', 'place' => 'Galway'],
            ['date' => '2011-01-02', 'temperature' => '8', 'place' => 'Berkeley'],
            ['date' => '2011-01-03', 'temperature' => '5', 'place' => 'Berkeley'],
        );

        self::assertSame(
            ['2011-01-01', '2011-01-02', '2011-01-03', '2011-01-01', '2011-01-02', '2011-01-03'],
            iterator_to_array($buffer->fetchColumn('date'))
        );
    }

    #[Test]
    public function it_can_return_a_column_by_offset(): void
    {
        $buffer = new Buffer();
        $buffer->insert(
            ['2011-01-01', '1'],
            ['2011-01-02', '-1'],
            ['2011-01-03', '0'],
            ['2011-01-01', '6'],
            ['2011-01-02', '8'],
            ['2011-01-03', '5'],
        );

        self::assertSame(
            ['2011-01-01', '2011-01-02', '2011-01-03', '2011-01-01', '2011-01-02', '2011-01-03'],
            iterator_to_array($buffer->fetchColumn())
        );
    }

    #[Test]
    public function it_can_return_a_column_by_offset_even_when_theres_a_header(): void
    {
        $buffer = new Buffer(['date', 'temperature', 'place']);
        $buffer->insert(
            ['date' => '2011-01-01', 'temperature' => '1', 'place' => 'Berkeley'],
            ['date' => '2011-01-02', 'temperature' => '-1', 'place' => 'Berkeley'],
            ['date' => '2011-01-03', 'temperature' => '0', 'place' => 'Galway'],
            ['date' => '2011-01-01', 'temperature' => '6', 'place' => 'Berkeley'],
            ['date' => '2011-01-02', 'temperature' => '8', 'place' => 'Galway'],
            ['date' => '2011-01-03', 'temperature' => '5', 'place' => 'Berkeley'],
        );

        self::assertSame(
            ['2011-01-01', '2011-01-02', '2011-01-03', '2011-01-01', '2011-01-02', '2011-01-03'],
            iterator_to_array($buffer->fetchColumn())
        );
    }

    #[Test]
    public function it_reduces_named_records_with_their_original_offsets(): void
    {
        $buffer = new Buffer(['amount']);
        $buffer->insert([10], [20], [30]);
        $buffer->delete(Offset::filterOn('=', 1));

        $result = $buffer->reduce(static function (?array $amounts, array $row, int|string $offset = -1): array {
            $amounts[$offset] = $row['amount'];

            return $amounts;
        });

        self::assertSame([0 => 10, 2 => 30], $result);
    }

    #[Test]
    public function it_reduces_only_rows_present_at_the_start_of_the_call(): void
    {
        $buffer = new Buffer();
        $buffer->insert([10], [20]);

        $total = $buffer->reduce(static function (?int $sum, array $row, int|string $offset = -1) use ($buffer): int {
            if (0 === $offset) {
                $buffer->insert([30]);
            }

            return ($sum ?? 0) + $row[0];
        }, 5);

        self::assertSame(35, $total);
        self::assertSame(3, $buffer->recordCount());
    }

    #[Test]
    public function it_will_store_the_buffer_with_its_header(): void
    {
        $buffer = new Buffer(['date', 'temperature']);
        $buffer->insert(
            ['2011-01-01', '1'],
            ['2011-01-02', '-1'],
        );

        $writer = Writer::fromString();
        $res = $buffer->to($writer);

        self::assertSame(44, $res);
        self::assertSame("date,temperature\n2011-01-01,1\n2011-01-02,-1\n", $writer->toString());
    }

    #[Test]
    public function it_will_store_the_buffer_without_its_header(): void
    {
        $buffer = new Buffer(['date', 'temperature']);
        $buffer->insert(
            ['2011-01-01', '1'],
            ['2011-01-02', '-1'],
        );

        $writer = Writer::fromString();
        $res = $buffer->to($writer, Buffer::EXCLUDE_HEADER);

        self::assertSame(27, $res);
        self::assertSame("2011-01-01,1\n2011-01-02,-1\n", $writer->toString());
    }

    #[Test]
    public function it_will_store_the_buffer_without_its_header_if_none_exists(): void
    {
        $buffer = new Buffer();
        $buffer->insert(
            ['2011-01-01', '1'],
            ['2011-01-02', '-1'],
        );

        $writer = Writer::fromString();
        $res = $buffer->to($writer);

        self::assertSame(27, $res);
        self::assertSame("2011-01-01,1\n2011-01-02,-1\n", $writer->toString());
    }

    #[Test]
    public function it_can_validate_a_record_on_insertion(): void
    {
        $buffer = new Buffer();
        $buffer->addValidator(fn (array $row): bool => $row[1] >= 0, 'func1');

        $this->expectExceptionObject(CannotInsertRecord::triggerOnValidation('func1', ['column1', -1]));

        $buffer->insert(['column1', 1]);
        $buffer->insert(['column1', -1]);
    }

    #[Test]
    public function it_can_validate_a_record_on_update(): void
    {
        $buffer = new Buffer();
        $buffer->addValidator(fn (array $row): bool => $row[1] >= 0, 'func1');

        $this->expectExceptionObject(CannotInsertRecord::triggerOnValidation('func1', ['column1', -1]));

        $buffer->insert(['column1', 1]);
        $buffer->update(fn (array $row, int $offset): bool => 0 === $offset, [1 => -1]);
    }

    #[Test]
    public function it_keeps_header_mappings_local_to_each_iterator(): void
    {
        $buffer = new Buffer(['name', 'year']);
        $buffer->insert(['Jane', '2025'], ['John', '2026']);

        $names = $buffer->getRecords([0 => 'person']);
        $years = $buffer->getRecords([1 => 'date']);
        $names->rewind();
        $years->rewind();
        self::assertSame(['person' => 'Jane'], $names->current());
        self::assertSame(['date' => '2025'], $years->current());
        $names->next();
        self::assertSame(['person' => 'John'], $names->current());
        self::assertSame([['date' => '2025'], ['date' => '2026']], iterator_to_array($years));
        self::assertSame(['name' => 'Jane', 'year' => '2025'], $buffer->first());
    }

    #[Test]
    public function it_validates_a_custom_header_only_when_reading_a_row(): void
    {
        $buffer = new Buffer();
        $header = ['duplicate', 'duplicate'];
        self::assertSame([], iterator_to_array($buffer->getRecords($header)));
        $buffer->insert(['Jane', '2025']);
        $records = $buffer->getRecords($header);

        $this->expectException(SyntaxError::class);
        iterator_to_array($records);
    }

    #[Test]
    public function it_can_re_order_the_fields_using_the_header(): void
    {
        $buffer = new Buffer();
        $buffer->insert(
            ['moko', 'mibalé', 'misató'],
            ['un', 'deux', 'trois'],
            ['one', 'two', 'three'],
            ['unos', 'dos', 'tres'],
        );

        $res = iterator_to_array($buffer->getRecords([2 => 'column 1', 1 => 'column 2', 0 => 'column 3']));
        self::assertSame(['column 1' => 'misató', 'column 2' => 'mibalé', 'column 3' => 'moko'], $res[0]);
    }

    #[Test]
    public function it_uses_the_header_mapper_when_inferring_the_nth_record(): void
    {
        $buffer = new Buffer(['date', 'temperature', 'place']);
        $buffer->insert(
            ['2011-01-01', '1', 'Galway'],
            ['2011-01-02', '-1', 'Galway'],
        );

        self::assertSame(
            ['observedOn' => '2011-01-02', 'degrees' => -1, 'city' => 'Galway'],
            $buffer->nthInferred(1, null, ['observedOn', 'degrees', 'city'])
        );
    }

    #[Test]
    public function it_returns_an_empty_array_when_inferring_a_record_that_does_not_exist(): void
    {
        $buffer = new Buffer(['date', 'temperature', 'place']);
        $buffer->insert(['2011-01-01', '1', 'Galway']);

        self::assertSame([], $buffer->nth(1));
        self::assertSame([], $buffer->nthInferred(1));
        self::assertSame([], $buffer->nthInferred(1, null, ['observedOn', 'degrees', 'city']));
    }

    #[Test]
    public function it_fails_to_update_a_record_with_no_record(): void
    {
        $buffer = new Buffer();
        $buffer->insert(
            ['moko', 'mibalé', 'misató'],
            ['un', 'deux', 'trois'],
            ['one', 'two', 'three'],
            ['unos', 'dos', 'tres'],
        );

        $this->expectException(CannotInsertRecord::class);
        $buffer->update(fn (array $row, int $offset): bool => 1 === $offset, []);
    }

    #[Test]
    public function it_can_format_the_data_inserted(): void
    {
        $buffer = new Buffer();
        $buffer->addFormatter(fn (array $row): array => array_map(strtoupper(...), $row));
        $buffer->insert(['jane', 'doe']);
        self::assertSame(['JANE', 'DOE'], $buffer->nth(0));
    }

    #[Test]
    public function it_formats_the_data_before_validation(): void
    {
        $buffer = new Buffer();
        $buffer->addFormatter(fn (array $row): array => array_map(strtoupper(...), $row));
        $buffer->addValidator(fn (array $row): bool => strtolower((string) $row[1]) === $row[1], 'func1');

        $this->expectException(CannotInsertRecord::class);
        $buffer->insert(['jane', 'doe']);
    }

    #[Test]
    public function it_makes_a_difference_between_record_offset_first_and_last(): void
    {
        $csv = <<<CSV
date,temperature,place
2011-01-01,1,Galway
2011-01-02,-1,Galway
2011-01-03,0,Galway
2011-01-01,6,Berkeley
2011-01-02,8,Berkeley
2011-01-03,5,Berkeley
CSV;

        $document = Reader::fromString($csv);
        $document->setHeaderOffset(0);

        $buffer = Buffer::from($document->slice(2, 3));
        $bufferAsArray = iterator_to_array($buffer->getRecords());
        $firstRecord = ['date' => '2011-01-03', 'temperature' => '0', 'place' => 'Galway'];
        $lastRecord = ['date' => '2011-01-02', 'temperature' => '8', 'place' => 'Berkeley'];

        self::assertSame($firstRecord, $buffer->first());
        //offset 3 based on the original CSV document
        $index1 = $buffer->firstOffset();
        self::assertIsInt($index1);
        self::assertSame($firstRecord, $bufferAsArray[$index1]);
        self::assertSame($lastRecord, $buffer->last());
        //offset 5 based on the original CSV document
        $index2 = $buffer->lastOffset();
        self::assertIsInt($index2);
        self::assertSame($lastRecord, $bufferAsArray[$index2]);

        //delete all records except the first record!
        $buffer->delete(Column::filterOn('temperature', '<>', '0'));
        $index3 = $buffer->firstOffset();
        self::assertIsInt($index3);
        self::assertSame($firstRecord, $bufferAsArray[$index3]);

        $index4 = $buffer->lastOffset();
        self::assertIsInt($index4);
        self::assertSame($firstRecord, $bufferAsArray[$index4]);
    }

    #[Test]
    public function it_implements_the_truncate_method(): void
    {
        $buffer = new Buffer(['date', 'temperature', 'place']);
        $buffer->insert(
            ['date' => '2011-01-01', 'temperature' => '1', 'place' => null],
            ['date' => '2011-01-02', 'temperature' => '-1', 'place' => 'Berkeley'],
            ['date' => '2011-01-03', 'temperature' => '0', 'place' => 'Berkeley'],
            ['date' => '2011-01-01', 'temperature' => '6', 'place' => 'Galway'],
            ['date' => '2011-01-02', 'temperature' => '8', 'place' => 'Galway'],
            ['date' => '2011-01-03', 'temperature' => '5', 'place' => 'Galway'],
        );

        self::assertFalse($buffer->isEmpty());
        self::assertTrue($buffer->hasHeader());

        $buffer->truncate();

        self::assertTrue($buffer->isEmpty());
        self::assertTrue($buffer->hasHeader());
    }

    #[Test]
    public function it_reads_by_position_before_and_after_deleting_a_row(): void
    {
        $buffer = new Buffer(['id']);
        $buffer->insert([10], [20], [30]);

        self::assertSame(['id' => 20], $buffer->nth(1));
        self::assertSame([], $buffer->nth(3));

        $buffer->delete(fn (array $row): bool => 10 === $row['id']);

        self::assertSame(['id' => 20], $buffer->nth(0));
        self::assertSame(['id' => 30], $buffer->nth(1));
        self::assertSame([], $buffer->nth(2));
    }

    #[Test]
    public function it_maps_object_properties_with_an_unordered_header_mapper(): void
    {
        $person = new class () {
            public string $id;
            public string $name;
        };

        $buffer = new Buffer();
        $buffer->insert(['1', 'x', 'ann']);

        $first = [...$buffer->getRecordsAsObject($person::class, [2 => 'name', 0 => 'id'])][0];

        self::assertInstanceOf($person::class, $first);
        self::assertSame('1', $first->id);
        self::assertSame('ann', $first->name);
    }
}
