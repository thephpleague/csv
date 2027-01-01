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

namespace League\Csv\Serializer;

use Countable;
use DateTimeInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ReflectionProperty;
use Traversable;

use function preg_quote;

final class CastToIntTest extends TestCase
{
    public function testItFailsToInstantiateWithAnUnSupportedType(): void
    {
        $this->expectException(MappingFailed::class);

        new CastToInt(new ReflectionProperty((new class () {
            public string $string;
        })::class, 'string'));
    }

    #[DataProvider('providesValidStringForInt')]
    public function testItCanConvertToArraygWithoutArguments(
        ReflectionProperty $property,
        string|float|int|null $input,
        ?int $default,
        int|float|null $expected
    ): void {
        $cast = new CastToInt($property);
        $cast->setOptions($default);

        self::assertSame($expected, $cast->toVariable($input));
    }

    public static function providesValidStringForInt(): iterable
    {
        $class = new class () {
            public ?float $nullableFloat = null;
            public ?int $nullableInt = null;
            public DateTimeInterface|int|null $unionType = null;
            public int|float|null $number = null;
        };

        yield 'positive integer' => [
            'property' => new ReflectionProperty($class::class, 'nullableInt'),
            'input' => '1',
            'default' => null,
            'expected' => 1,
        ];

        yield 'zero' => [
            'property' => new ReflectionProperty($class::class, 'nullableInt'),
            'input' => '0',
            'default' => null,
            'expected' => 0,
        ];

        yield 'negative integer' => [
            'property' => new ReflectionProperty($class::class, 'nullableInt'),
            'input' => '-10',
            'default' => null,
            'expected' => -10,
        ];

        yield 'null value' => [
            'property' => new ReflectionProperty($class::class, 'nullableInt'),
            'input' => null,
            'default' => null,
            'expected' => null,
        ];

        yield 'null value with default value' => [
            'property' => new ReflectionProperty($class::class, 'nullableInt'),
            'input' => null,
            'default' => 10,
            'expected' => 10,
        ];

        yield 'conversion of the null value with a nullable float' => [
            'property' => new ReflectionProperty($class::class, 'nullableFloat'),
            'input' => null,
            'default' => 10,
            'expected' => 10,
        ];

        yield 'conversion with float' => [
            'property' => new ReflectionProperty($class::class, 'nullableFloat'),
            'input' => '1',
            'default' => null,
            'expected' => 1,
        ];

        yield 'with union type' => [
            'property' => new ReflectionProperty($class::class, 'unionType'),
            'input' => '23',
            'default' => 42,
            'expected' => 23,
        ];

        yield 'with nullable union type' => [
            'property' => new ReflectionProperty($class::class, 'unionType'),
            'input' => null,
            'default' => 42,
            'expected' => 42,
        ];

        yield 'integer type' => [
            'property' => new ReflectionProperty($class::class, 'nullableInt'),
            'input' => -10,
            'default' => null,
            'expected' => -10,
        ];

        yield 'float type' => [
            'property' => new ReflectionProperty($class::class, 'nullableInt'),
            'input' => -10.0,
            'default' => null,
            'expected' => -10,
        ];

        yield 'integer string with an int|float type' => [
            'property' => new ReflectionProperty($class::class, 'number'),
            'input' => '1',
            'default' => null,
            'expected' => 1,
        ];

        yield 'float string with an int|float type' => [
            'property' => new ReflectionProperty($class::class, 'number'),
            'input' => '-1.5',
            'default' => null,
            'expected' => -1.5,
        ];

        yield 'float with an int|float type' => [
            'property' => new ReflectionProperty($class::class, 'number'),
            'input' => 1.5,
            'default' => null,
            'expected' => 1.5,
        ];

        yield 'large float with an int|float type' => [
            'property' => new ReflectionProperty($class::class, 'number'),
            'input' => 1e25,
            'default' => null,
            'expected' => 1e25,
        ];

        yield 'null value with an int|float type' => [
            'property' => new ReflectionProperty($class::class, 'number'),
            'input' => null,
            'default' => 42,
            'expected' => 42,
        ];
    }

    #[DataProvider('providesFloatsForInt')]
    public function testItFailsToConvertFloats(string $propertyName): void
    {
        $object = new class () {
            public ?int $nullableInt = null;
            public ?float $nullableFloat = null;
        };

        $this->expectException(TypeCastingFailed::class);

        (new CastToInt(new ReflectionProperty($object::class, $propertyName)))->toVariable('1.5');
    }

    public static function providesFloatsForInt(): iterable
    {
        return [
            'int type' => ['propertyName' => 'nullableInt'],
            'float type' => ['propertyName' => 'nullableFloat'],
        ];
    }

    #[DataProvider('providesInvalidNumbersForIntFloat')]
    public function testItFailsToConvertInvalidNumbersWithAnIntFloatType(string $value): void
    {
        $object = new class () {
            public int|float $number;
        };

        $this->expectException(TypeCastingFailed::class);

        (new CastToInt(new ReflectionProperty($object::class, 'number')))->toVariable($value);
    }

    public static function providesInvalidNumbersForIntFloat(): iterable
    {
        return [
            'not a number' => ['value' => '00foobar'],
            'leading zeros' => ['value' => '007'],
            'whole number too large for an integer' => ['value' => '9400111899223197428490'],
            'signed whole number too large for an integer' => ['value' => ' -9400111899223197428490 '],
        ];
    }

    public function testItFailsToConvertNonIntegerString(): void
    {
        $object = new class () {
            public ?int $nullableInt = null;
        };

        $this->expectException(TypeCastingFailed::class);
        $this->expectExceptionMessageMatches('/Casting the property `'.preg_quote($object::class, '/').'::nullableInt` using the record field `nullableInt` failed;/');

        (new CastToInt(new ReflectionProperty($object::class, 'nullableInt')))->toVariable('00foobar');
    }

    #[DataProvider('invalidPropertyName')]
    public function testItWillThrowIfNotTypeAreSupported(string $propertyName): void
    {
        $this->expectException(MappingFailed::class);

        $class = new class () {
            public ?bool $nullableBool = null;
            public DateTimeInterface|string $invalidUnionType;
            public Countable&Traversable $intersectionType;
        };

        new CastToInt(new ReflectionProperty($class::class, $propertyName));
    }

    public static function invalidPropertyName(): iterable
    {
        return [
            'named type not supported' => ['propertyName' => 'nullableBool'],
            'union type not supported' => ['propertyName' => 'invalidUnionType'],
            'intersection type not supported' => ['propertyName' => 'intersectionType'],
        ];
    }
}
