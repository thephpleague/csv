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

namespace League\Csv\Schema;

use Iterator;
use IteratorAggregate;
use League\Csv\Reader;
use PHPUnit\Framework\TestCase;
use ValueError;

use function iterator_to_array;

final class SchemaTest extends TestCase
{
    private function field(string $name): Field
    {
        return new CustomField(fn (mixed $value): mixed => $value, $name, 0.95);
    }

    public function testConstructAndCount(): void
    {
        $schema = new Schema([
            'name' => $this->field('string'),
            'age' => $this->field('numeric'),
        ]);

        self::assertCount(2, $schema);
    }

    public function testConstructThrowsOnDuplicateKey(): void
    {
        $test = new class () implements IteratorAggregate {
            public function getIterator(): Iterator
            {
                yield 'a' => new StringField();
                yield 'a' => new BooleanField();
            }
        };

        $this->expectException(ValueError::class);
        new Schema($test);
    }

    public function testIsEmpty(): void
    {
        $schema = new Schema();
        self::assertTrue($schema->isEmpty());

        $schema = new Schema(['name' => $this->field('string')]);
        self::assertFalse($schema->isEmpty());
    }

    public function testAllReturnsFields(): void
    {
        $fields = [
            'name' => $this->field('string'),
        ];

        $schema = new Schema($fields);

        self::assertSame($fields, $schema->all());
    }

    public function testNames(): void
    {
        $schema = new Schema([
            'name' => $this->field('string'),
            'age' => $this->field('numeric'),
        ]);

        self::assertSame(['name', 'age'], $schema->names());
    }

    public function testTypes(): void
    {
        $schema = new Schema([
            'name' => $this->field('string'),
            'age' => $this->field('numeric'),
        ]);

        self::assertSame([
            'name' => 'custom(string)',
            'age' => 'custom(numeric)',
        ], $schema->types());
    }

    public function testHas(): void
    {
        $schema = new Schema([
            'name' => $this->field('string'),
        ]);

        self::assertTrue($schema->has('name'));
        self::assertFalse($schema->has('age'));
    }

    public function testGetReturnsField(): void
    {
        $field = $this->field('string');

        $schema = new Schema([
            'name' => $field,
        ]);

        self::assertSame($field, $schema->get('name'));
    }

    public function testGetThrowsOnMissingKey(): void
    {
        $schema = new Schema();

        $this->expectException(ValueError::class);

        $schema->get('missing');
    }

    public function testIterator(): void
    {
        $fields = [
            'name' => $this->field('string'),
            'age' => $this->field('numeric'),
        ];

        $schema = new Schema($fields);

        $result = [];
        foreach ($schema as $key => $field) {
            $result[$key] = $field;
        }

        self::assertSame($fields, $result);
    }

    public function testMap(): void
    {
        $schema = new Schema([
            'name' => $this->field('string'),
            'age' => $this->field('numeric'),
        ]);

        $result = iterator_to_array(
            $schema->map(fn (Field $field, $key) => $field->name())
        );

        self::assertSame([
            'name' => 'custom(string)',
            'age' => 'custom(numeric)',
        ], $result);
    }

    public function testAppendKeepsNumericNames(): void
    {
        $schema = (new Schema(['name' => $this->field('string'), '2024' => $this->field('numeric')]))
            ->append('2025', $this->field('numeric'));

        self::assertSame(['name', 2024, 2025], $schema->names());
    }

    public function testGetByNumericIndex(): void
    {
        $fields = [
            $this->field('string'),
            $this->field('numeric'),
        ];

        $schema = new Schema($fields);

        self::assertSame('custom(string)', $schema->get(0)->name());
        self::assertSame('custom(numeric)', $schema->get(1)->name());
    }

    public function testParseFindsTheFieldsByNameOnceAFieldIsRemoved(): void
    {
        $reader = Reader::fromString("id,name,age\n1,john,25\n2,jane,30");
        $reader->setHeaderOffset(0);
        $schema = $reader->inferSchema();

        self::assertSame([
            ['name' => 'john', 'age' => 25],
            ['name' => 'jane', 'age' => 30],
        ], iterator_to_array($schema->remove('id')->parse($reader), false));

        self::assertSame([
            ['age' => '25', 'name' => 'john'],
            ['age' => '30', 'name' => 'jane'],
        ], iterator_to_array((new Schema(['age' => new StringField(), 'name' => new StringField()]))->parse($reader), false));
    }

    public function testParseFindsTheFieldsByOffsetWithoutHeader(): void
    {
        $reader = Reader::fromString("1,john,25\n2,jane,30");

        self::assertSame([
            [1 => 'john', 2 => 25],
            [1 => 'jane', 2 => 30],
        ], iterator_to_array($reader->inferSchema()->remove(0)->parse($reader), false));

        self::assertSame(
            [[2 => '25'], [2 => '30']],
            iterator_to_array((new Schema([2 => new StringField()]))->parse($reader), false)
        );
    }

    public function testParseUsesTheHeaderGivenForTheInference(): void
    {
        $reader = Reader::fromString("id,name,age\n1,john,25\n2,jane,30");
        $reader->setHeaderOffset(0);
        $header = [2 => 'years', 1 => 'first_name'];
        $expected = [
            ['years' => 25, 'first_name' => 'john'],
            ['years' => 30, 'first_name' => 'jane'],
        ];

        self::assertSame($expected, iterator_to_array($reader->inferRecords(null, $header), false));
        self::assertSame($expected, iterator_to_array($reader->inferSchema(null, $header)->parse($reader), false));
        self::assertSame(
            [['first_name' => 'john'], ['first_name' => 'jane']],
            iterator_to_array($reader->inferSchema(null, $header)->remove('years')->parse($reader), false)
        );
    }

    public function testParseUsesTheFieldsPositionWithAnotherHeader(): void
    {
        $reader = Reader::fromString("1,john\n2,jane");
        $schema = new Schema(['id' => new StringField(), 'name' => new StringField()]);

        self::assertSame([
            ['id' => '1', 'name' => 'john'],
            ['id' => '2', 'name' => 'jane'],
        ], iterator_to_array($schema->parse($reader), false));
    }

    public function testParseIgnoresTheEmptyColumnsOfTheHeader(): void
    {
        $reader = Reader::fromString("id,name,,\n1,john,,");
        $reader->setHeaderOffset(0);
        $schema = new Schema(['name' => new StringField(), 'id' => new StringField()]);

        self::assertSame([['name' => 'john', 'id' => '1']], iterator_to_array($schema->parse($reader), false));
    }

    public function testParseUsesTheFieldsPositionWithNumericNames(): void
    {
        $reader = Reader::fromString('10.5,11.2');
        $schema = new Schema([2024 => new StringField(), 2025 => new StringField()]);

        self::assertSame([[2024 => '10.5', 2025 => '11.2']], iterator_to_array($schema->parse($reader), false));
    }

    public function testParseUsesTheFieldsPositionOnceAFieldIsAppended(): void
    {
        $reader = Reader::fromString('12,john,25');
        $schema = $reader->inferSchema(null, ['id', 'name'])->append('age', new StringField());

        self::assertSame([['id' => 12, 'name' => 'john', 'age' => '25']], iterator_to_array($schema->parse($reader), false));
    }

    public function testHasWithNumericIndex(): void
    {
        $schema = new Schema([
            $this->field('string'),
        ]);

        self::assertTrue($schema->has(0));
        self::assertFalse($schema->has(1));
    }
}
