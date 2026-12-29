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
use stdClass;
use Traversable;

final class CastToBoolTest extends TestCase
{
    public function testItFailsWithNonSupportedType(): void
    {
        $this->expectException(MappingFailed::class);

        new CastToBool(new ReflectionProperty((new class () {
            public string $string;
        })::class, 'string'));
    }

    #[DataProvider('providesInvalidInputValue')]
    public function testItFailsWithInvalidInputValue(string $input): void
    {
        $cast = new CastToBool(new ReflectionProperty((new class () {
            public bool $boolean;
        })::class, 'boolean'));

        $this->expectException(TypeCastingFailed::class);

        $cast->toVariable($input);
    }

    public static function providesInvalidInputValue(): iterable
    {
        yield 'unrecognized word' => ['input' => 'garbage'];
        yield 'unrecognized number' => ['input' => '2'];
    }

    #[DataProvider('providesValidInputValue')]
    public function testItCanConvertStringToBool(
        ReflectionProperty $propertyType,
        ?bool $default,
        string|bool|null $input,
        ?bool $expected
    ): void {
        $cast = new CastToBool($propertyType);
        $cast->setOptions($default);

        self::assertSame($expected, $cast->toVariable($input));
    }

    public static function providesValidInputValue(): iterable
    {
        yield 'with a true type - true' => [
            'propertyType' => new ReflectionProperty((new class () {
                public bool $boolean;
            })::class, 'boolean'),
            'default' => null,
            'input' => 'true',
            'expected' => true,
        ];

        yield 'with a true type - yes' => [
            'propertyType' => new ReflectionProperty((new class () {
                public bool $boolean;
            })::class, 'boolean'),
            'default' => null,
            'input' => 'yes',
            'expected' => true,
        ];

        yield 'with a true type - 1' => [
            'propertyType' => new ReflectionProperty((new class () {
                public bool $boolean;
            })::class, 'boolean'),
            'default' => null,
            'input' => '1',
            'expected' => true,
        ];

        yield 'with a false type - false' => [
            'propertyType' => new ReflectionProperty((new class () {
                public bool $boolean;
            })::class, 'boolean'),
            'default' => null,
            'input' => 'false',
            'expected' => false,
        ];

        yield 'with a false type - no' => [
            'propertyType' => new ReflectionProperty((new class () {
                public bool $boolean;
            })::class, 'boolean'),
            'default' => null,
            'input' => 'no',
            'expected' => false,
        ];

        yield 'with a false type - 0' => [
            'propertyType' => new ReflectionProperty((new class () {
                public bool $boolean;
            })::class, 'boolean'),
            'default' => null,
            'input' => '0',
            'expected' => false,
        ];

        yield 'with a null type' => [
            'propertyType' => new ReflectionProperty((new class () {
                public ?bool $boolean = null;
            })::class, 'boolean'),
            'default' => null,
            'input' => null,
            'expected' => null,
        ];

        yield 'with another default type' => [
            'propertyType' => new ReflectionProperty((new class () {
                public ?bool $nullableBool = null;
            })::class, 'nullableBool'),
            'default' => false,
            'input' => null,
            'expected' => false,
        ];

        yield 'with the mixed type' => [
            'propertyType' => new ReflectionProperty((new class () {
                public mixed $mixed;
            })::class, 'mixed'),
            'default' => null,
            'input' => 'YES',
            'expected' => true,
        ];

        yield 'with union type' => [
            'propertyType' => new ReflectionProperty((new class () {
                public DateTimeInterface|bool|null $unionType = null;
            })::class, 'unionType'),
            'default' =>  false,
            'input' => 'yes',
            'expected' => true,
        ];

        yield 'with nullable union type' => [
            'propertyType' => new ReflectionProperty((new class () {
                public DateTimeInterface|bool|null $unionType = null;
            })::class, 'unionType'),
            'default' => false,
            'input' => null,
            'expected' => false,
        ];

        yield 'with a boolean false value' => [
            'propertyType' => new ReflectionProperty((new class () {
                public DateTimeInterface|bool|null $unionType = null;
            })::class, 'unionType'),
            'default' => false,
            'input' => false,
            'expected' => false,
        ];

        yield 'with a boolean true value' => [
            'propertyType' => new ReflectionProperty((new class () {
                public DateTimeInterface|bool|null $unionType = null;
            })::class, 'unionType'),
            'default' => false,
            'input' => true,
            'expected' => true,
        ];
    }

    #[DataProvider('nullableLiteralInputs')]
    public function testItMapsNullableBooleanLiterals(
        bool|string|null $trueInput,
        bool|string|null $falseInput,
        bool|string|null $unionInput,
        ?true $expectedTrue,
        ?false $expectedFalse,
        bool $invalid = false,
    ): void {
        $class = new class () {
            #[MapCell(options: ['default' => true])]
            public ?true $enabled;
            public stdClass|false|null $union;
            private ?false $disabled;

            #[MapCell('disabled')]
            public function setDisabled(?false $disabled): void
            {
                $this->disabled = $disabled;
            }

            public function disabled(): ?false
            {
                return $this->disabled;
            }
        };

        if ($invalid) {
            $this->expectException(TypeCastingFailed::class);
        }

        $mapped = Denormalizer::assign($class::class, [
            'enabled' => $trueInput,
            'disabled' => $falseInput,
            'union' => $unionInput,
        ]);

        self::assertInstanceOf($class::class, $mapped);
        self::assertSame($expectedTrue, $mapped->enabled);
        self::assertSame($expectedFalse, $mapped->disabled());
        self::assertSame($expectedFalse, $mapped->union);
    }

    public static function nullableLiteralInputs(): iterable
    {
        yield 'matching literals' => ['yes', 'no', false, true, false];
        yield 'empty fields use the default or null' => ['', '', null, true, null];
        yield 'wrong value for nullable true property' => ['no', false, false, null, null, true];
        yield 'wrong value for nullable false setter' => [true, 'yes', false, null, null, true];
        yield 'wrong value for nullable union with false' => [true, false, 'yes', null, null, true];
        yield 'wrong boolean for nullable true property' => [false, false, false, null, null, true];
        yield 'wrong boolean for nullable false setter' => [true, true, false, null, null, true];
        yield 'wrong boolean for nullable union with false' => [true, false, true, null, null, true];
    }

    public function testItRejectsAnIncompatibleDefaultForANullableBooleanLiteral(): void
    {
        $class = new class () {
            #[MapCell(options: ['default' => false])]
            public ?true $enabled;
        };

        $this->expectException(TypeCastingFailed::class);

        Denormalizer::assign($class::class, ['enabled' => null]);
    }

    #[DataProvider('invalidPropertyName')]
    public function testItWillThrowIfNotTypeAreSupported(string $propertyName): void
    {
        $this->expectException(MappingFailed::class);

        $class = new class () {
            public ?bool $nullableBool = null;
            public bool $boolean;
            public mixed $mixed;
            public string $string;
            public ?int $nullableInt = null;
            public DateTimeInterface|bool|null $unionType = null;
            public DateTimeInterface|string $invalidUnionType;
            public Countable&Traversable $intersectionType;
        };

        $reflectionProperty = new ReflectionProperty($class::class, $propertyName);

        new CastToBool($reflectionProperty);
    }

    public static function invalidPropertyName(): iterable
    {
        return [
            'named type not supported' => ['propertyName' => 'nullableInt'],
            'union type not supported' => ['propertyName' => 'invalidUnionType'],
            'intersection type not supported' => ['propertyName' => 'intersectionType'],
        ];
    }
}
