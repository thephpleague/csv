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

final class CastToStringTest extends TestCase
{
    public function testNullOnlyPropertyRejectsStringDefault(): void
    {
        $class = new class () {
            public null $value;
        };
        $cast = new CastToString(new ReflectionProperty($class::class, 'value'));
        self::assertNull($cast->toVariable(null));

        $cast->setOptions(default: 'fallback');
        $this->expectException(TypeCastingFailed::class);
        $cast->toVariable(null);
    }

    public function testItFailsWithNonSupportedType(): void
    {
        $this->expectException(MappingFailed::class);

        new CastToString(new ReflectionProperty((new class () {
            public int $int;
        })::class, 'int'));
    }

    public function testItCastsIntegerAndFloatValuesToString(): void
    {
        $class = new class () {
            public string $string;
            public ?string $nullableString = null;
        };

        $nullable = new CastToString(new ReflectionProperty($class::class, 'nullableString'));
        self::assertSame('4207', $nullable->toVariable(4207));
        self::assertSame('1.5', $nullable->toVariable(1.5));

        $nonNullable = new CastToString(new ReflectionProperty($class::class, 'string'));
        self::assertSame('4207', $nonNullable->toVariable(4207));
    }

    public function testItFailsWithBooleanValueInsteadOfReturningNull(): void
    {
        $class = new class () {
            public ?string $nullableString = null;
        };
        $cast = new CastToString(new ReflectionProperty($class::class, 'nullableString'));

        $this->expectException(TypeCastingFailed::class);
        $cast->toVariable(true);
    }

    #[DataProvider('providesValidInputValue')]
    public function testItCanConvertStringToBool(
        ReflectionProperty $reflectionProperty,
        ?string $default,
        ?string $input,
        ?string $expected
    ): void {
        $cast = new CastToString($reflectionProperty);
        $cast->setOptions($default);

        self::assertSame($expected, $cast->toVariable($input));
    }

    public static function providesValidInputValue(): iterable
    {
        $class = new class () {
            public float $float;
            public ?float $nullableFloat = null;
            public int $int;
            public ?int $nullableInt = null;
            public string $string;
            public ?string $nullableString = null;
            public ?bool $nullableBool = null;
            public bool $boolean;
            public mixed $mixed;
            public ?iterable $nullableIterable = null;
            public array $array;
            public DateTimeInterface|string|null $unionType = null;
            public DateTimeInterface|int $invalidUnionType;
            public Countable&Traversable $intersectionType;
        };

        yield 'with a string/nullable type' => [
            'reflectionProperty' => new ReflectionProperty($class::class, 'nullableString'),
            'default' => null,
            'input' => 'true',
            'expected' => 'true',
        ];

        yield 'with a string type' => [
            'reflectionProperty' => new ReflectionProperty($class::class, 'string'),
            'default' => null,
            'input' => 'yes',
            'expected' => 'yes',
        ];

        yield 'with a nullable string type and the null value' => [
            'reflectionProperty' => new ReflectionProperty($class::class, 'nullableString'),
            'default' => null,
            'input' => null,
            'expected' => null,
        ];

        yield 'with a nullable string type and a non null default value' => [
            'reflectionProperty' => new ReflectionProperty($class::class, 'nullableString'),
            'default' => 'foo',
            'input' => null,
            'expected' => 'foo',
        ];

        yield 'with union type' => [
            'reflectionProperty' => new ReflectionProperty($class::class, 'unionType'),
            'default' => 'foo',
            'input' => 'tata',
            'expected' => 'tata',
        ];

        yield 'with nullable union type' => [
            'reflectionProperty' => new ReflectionProperty($class::class, 'unionType'),
            'default' => 'foo',
            'input' => null,
            'expected' => 'foo',
        ];
    }

    #[DataProvider('invalidPropertyName')]
    public function testItWillThrowIfNotTypeAreSupported(string $propertyName): void
    {
        $this->expectException(MappingFailed::class);

        $class = new class () {
            public float $float;
            public ?float $nullableFloat = null;
            public int $int;
            public ?int $nullableInt = null;
            public string $string;
            public ?string $nullableString = null;
            public ?bool $nullableBool = null;
            public bool $boolean;
            public mixed $mixed;
            public ?iterable $nullableIterable = null;
            public array $array;
            public DateTimeInterface|string|null $unionType = null;
            public DateTimeInterface|int $invalidUnionType;
            public Countable&Traversable $intersectionType;
        };

        new CastToString(new ReflectionProperty($class::class, $propertyName));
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
