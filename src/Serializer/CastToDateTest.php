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
use DateTime;
use DateTimeImmutable;
use DateTimeInterface;
use DateTimeZone;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ReflectionParameter;
use ReflectionProperty;

use function preg_quote;

final class CastToDateTest extends TestCase
{
    public function testItCanConvertADateWithoutArguments(): void
    {
        $cast = new CastToDate(new ReflectionProperty((new class () {
            public DateTime $dateTime;
        })::class, 'dateTime'));
        $date = $cast->toVariable('2023-10-30');

        self::assertInstanceOf(DateTime::class, $date);
        self::assertSame('30-10-2023', $date->format('d-m-Y'));
    }

    public function testItCanConvertADateWithASpecificFormat(): void
    {
        $cast = new CastToDate(new ReflectionProperty((new class () {
            public DateTimeInterface $dateTimeInterface;
        })::class, 'dateTimeInterface'));
        $cast->setOptions(format:'!Y-m-d', timezone: 'Africa/Kinshasa');
        $date = $cast->toVariable('2023-10-30');

        self::assertInstanceOf(DateTimeImmutable::class, $date);
        self::assertSame('30-10-2023 00:00:00', $date->format('d-m-Y H:i:s'));
        self::assertEquals(new DateTimeZone('Africa/Kinshasa'), $date->getTimezone());
    }

    public function testItCanConvertAnIntegerTimestamp(): void
    {
        $cast = new CastToDate(new ReflectionProperty((new class () {
            public DateTimeImmutable $dateTimeImmutable;
        })::class, 'dateTimeImmutable'));
        $cast->setOptions(format: 'U');

        self::assertSame('2025-12-27 01:46:40', $cast->toVariable(1766800000)?->format('Y-m-d H:i:s'));
        self::assertSame('1970-01-01 00:00:00', $cast->toVariable(0)?->format('Y-m-d H:i:s'));
    }

    public function testItRequiresAFormatToConvertAnInteger(): void
    {
        $cast = new CastToDate(new ReflectionProperty((new class () {
            public DateTimeImmutable $dateTimeImmutable;
        })::class, 'dateTimeImmutable'));
        $cast->setOptions(format: '!Y');

        self::assertSame('2021-01-01 00:00:00', $cast->toVariable(2021)?->format('Y-m-d H:i:s'));

        $cast->setOptions();

        $this->expectException(TypeCastingFailed::class);

        $cast->toVariable(2021);
    }

    public function testItCanConvertAnObjectImplementingTheDateTimeInterface(): void
    {
        $cast = new CastToDate(new ReflectionProperty((new class () {
            public MyDate $myDate;
        })::class, 'myDate'));
        $date = $cast->toVariable('2023-10-30');

        self::assertInstanceOf(MyDate::class, $date);
        self::assertSame('30-10-2023', $date->format('d-m-Y'));
    }

    public function testItCanConvertAnObjectImplementingAnInterfaceThatExtendsDateTimeInterface(): void
    {
        $cast = new CastToDate(new ReflectionProperty((new class () {
            public ?MyDateInterface $myDateInterface = null;
        })::class, 'myDateInterface'));
        $cast->setOptions(className: MyDate::class);

        $date = $cast->toVariable('2023-10-30');

        self::assertInstanceOf(MyDate::class, $date);
        self::assertSame('30-10-2023', $date->format('d-m-Y'));
    }

    public function testItFailsConversionIfImplementationForTheCustomeInterfaceThatExtendsDateTimeInterfaceIsGiven(): void
    {
        $this->expectException(MappingFailed::class);
        $this->expectExceptionMessage('`myDateInterface` type is `'.MyDateInterface::class.'` but the specified class via the `$className` argument is invalid or could not be found.');

        $cast = new CastToDate(new ReflectionProperty((new class () {
            public ?MyDateInterface $myDateInterface = null;
        })::class, 'myDateInterface'));
        $cast->setOptions();
        $cast->toVariable('2023-10-30');
    }

    public function testItCShouldThrowIfNoConversionIsPossible(): void
    {
        $object = new class () {
            public ?MyDateInterface $dateTimeInterface = null;
        };

        $this->expectException(TypeCastingFailed::class);
        $this->expectExceptionMessageMatches('/Casting the property `'.preg_quote($object::class, '/').'::dateTimeInterface` using the record field `dateTimeInterface` failed;/');

        (new CastToDate(new ReflectionProperty($object::class, 'dateTimeInterface')))->toVariable('DateClass');
    }

    public function testItShouldThrowIfNoConversionIsPossibleWithASpecificFormat(): void
    {
        $object = new class () {
            public ?DateTimeInterface $dateTimeInterface = null;
        };

        $this->expectException(TypeCastingFailed::class);
        $this->expectExceptionMessageMatches('/Casting the property `'.preg_quote($object::class, '/').'::dateTimeInterface` using the record field `dateTimeInterface` failed;/');

        $cast = new CastToDate(new ReflectionProperty($object::class, 'dateTimeInterface'));
        $cast->setOptions(format: 'Y-m-d');
        $cast->toVariable('DateClass');
    }

    #[DataProvider('missingCalendarDates')]
    public function testItShouldThrowIfTheDateDoesNotExistInTheCalendar(?string $format, string $value): void
    {
        $cast = new CastToDate(new ReflectionProperty((new class () {
            public ?DateTimeInterface $dateTimeInterface = null;
        })::class, 'dateTimeInterface'));
        $cast->setOptions(format: $format);

        $this->expectException(TypeCastingFailed::class);

        $cast->toVariable($value);
    }

    public static function missingCalendarDates(): iterable
    {
        yield 'day missing from the month' => ['format' => null, 'value' => '2024-02-31'];
        yield 'zero date' => ['format' => null, 'value' => '0000-00-00'];
        yield 'day missing from the month with a format' => ['format' => '!d/m/Y', 'value' => '31/02/2024'];
        yield 'leap day outside of a leap year' => ['format' => '!Y-m-d', 'value' => '2023-02-29'];
        yield 'day and month swapped' => ['format' => '!d/m/Y', 'value' => '03/25/2024'];
        yield 'zero date with a format' => ['format' => 'Y-m-d H:i:s', 'value' => '0000-00-00 00:00:00'];
    }

    #[DataProvider('existingDates')]
    public function testItConvertsDatesThatExistInTheCalendar(?string $format, string $value, string $expected): void
    {
        $cast = new CastToDate(new ReflectionProperty((new class () {
            public ?DateTimeInterface $dateTimeInterface = null;
        })::class, 'dateTimeInterface'));
        $cast->setOptions(format: $format);

        self::assertSame($expected, $cast->toVariable($value)?->format('Y-m-d H:i'));
    }

    public static function existingDates(): iterable
    {
        yield 'leap day' => ['format' => '!d/m/Y', 'value' => '29/02/2024', 'expected' => '2024-02-29 00:00'];
        yield 'month only' => ['format' => '!m/Y', 'value' => '02/2024', 'expected' => '2024-02-01 00:00'];
        yield 'relative date' => ['format' => null, 'value' => 'last day of february 2024 00:00', 'expected' => '2024-02-29 00:00'];
        yield 'midnight written as 24:00' => ['format' => 'd/m/Y H:i', 'value' => '31/12/2024 24:00', 'expected' => '2025-01-01 00:00'];
        yield 'trailing data allowed by the format' => ['format' => '!Y-m-d+', 'value' => '2024-02-29 (Thursday)', 'expected' => '2024-02-29 00:00'];
    }

    public function testItCShouldThrowIfTheOptionsAreInvalid(): void
    {
        $this->expectException(MappingFailed::class);

        $cast = new CastToDate(new ReflectionProperty((new class () {
            public ?MyDateInterface $dateTimeInterface = null;
        })::class, 'dateTimeInterface'));
        $cast->setOptions('2023-11-11', 'Y-m-d', 'Europe\Blan');
    }

    public function testItReturnsNullWhenTheVariableIsNullable(): void
    {
        $cast = new CastToDate(new ReflectionProperty((new class () {
            public ?DateTime $nullableDateTime = null;
        })::class, 'nullableDateTime'));

        self::assertNull($cast->toVariable(null));
    }

    public function testItCanConvertADateWithADefaultValue(): void
    {
        $cast = new CastToDate(new ReflectionProperty((new class () {
            public ?DateTimeInterface $nullableDateTimeInterface = null;
        })::class, 'nullableDateTimeInterface'));
        $cast->setOptions('2023-01-01', '!Y-m-d', 'Africa/Kinshasa');
        $date = $cast->toVariable(null);

        self::assertInstanceOf(DateTimeImmutable::class, $date);
        self::assertSame('01-01-2023 00:00:00', $date->format('d-m-Y H:i:s'));
        self::assertEquals(new DateTimeZone('Africa/Kinshasa'), $date->getTimezone());
    }

    public function testItReturnsTheValueWithUnionType(): void
    {
        $cast = new CastToDate(new ReflectionProperty((new class () {
            public DateTimeInterface|string|null $unionType = null;
        })::class, 'unionType'));
        $cast->setOptions('2023-01-01');

        self::assertEquals(new DateTimeImmutable('2023-01-01'), $cast->toVariable(null));
    }

    #[DataProvider('mixedAccessors')]
    public function testItCanConvertADateWithAMixedType(ReflectionProperty|ReflectionParameter $accessor): void
    {
        $cast = new CastToDate($accessor);
        $cast->setOptions(format: '!Y-m-d', timezone: 'Africa/Kinshasa');
        $date = $cast->toVariable('2023-10-30');

        self::assertInstanceOf(DateTimeImmutable::class, $date);
        self::assertSame('30-10-2023 00:00:00', $date->format('d-m-Y H:i:s'));
        self::assertEquals(new DateTimeZone('Africa/Kinshasa'), $date->getTimezone());
        self::assertNull($cast->toVariable(null));
        self::assertNull($cast->toVariable(''));
    }

    #[DataProvider('mixedAccessors')]
    public function testItCanConvertADateWithAMixedTypeAndAClassName(ReflectionProperty|ReflectionParameter $accessor): void
    {
        $cast = new CastToDate($accessor);
        $cast->setOptions(default: '2023-01-01', className: DateTime::class);

        self::assertEquals(new DateTime('2023-10-30'), $cast->toVariable('2023-10-30'));
        self::assertEquals(new DateTime('2023-01-01'), $cast->toVariable(null));
    }

    #[DataProvider('mixedAccessorsWithInvalidClassName')]
    public function testItFailsWithAMixedTypeAndAnInvalidClassName(ReflectionProperty|ReflectionParameter $accessor, string $className): void
    {
        $cast = new CastToDate($accessor);

        $this->expectException(MappingFailed::class);
        $this->expectExceptionMessage('the specified class via the `$className` argument is invalid or could not be found.');

        $cast->setOptions(className: $className); /* @phpstan-ignore-line */
    }

    /**
     * @return iterable<string, array{accessor: ReflectionProperty|ReflectionParameter}>
     */
    public static function mixedAccessors(): iterable
    {
        $class = new class () {
            public mixed $mixed;
            public $untyped; /* @phpstan-ignore-line */

            public function setMixed(mixed $date): void
            {
            }

            public function setUntyped($date): void /* @phpstan-ignore-line */
            {
            }
        };

        yield 'mixed property' => ['accessor' => new ReflectionProperty($class::class, 'mixed')];
        yield 'untyped property' => ['accessor' => new ReflectionProperty($class::class, 'untyped')];
        yield 'mixed argument' => ['accessor' => new ReflectionParameter([$class::class, 'setMixed'], 'date')];
        yield 'untyped argument' => ['accessor' => new ReflectionParameter([$class::class, 'setUntyped'], 'date')];
    }

    /**
     * @return iterable<string, array{accessor: ReflectionProperty|ReflectionParameter, className: string}>
     */
    public static function mixedAccessorsWithInvalidClassName(): iterable
    {
        foreach (self::mixedAccessors() as $name => $accessor) {
            yield $name.' with an unknown class' => [...$accessor, 'className' => 'UnknownClass'];
            yield $name.' with an interface' => [...$accessor, 'className' => MyDateInterface::class];
            yield $name.' with a class which is not a date' => [...$accessor, 'className' => DateTimeZone::class];
        }
    }

    #[DataProvider('invalidPropertyName')]
    public function testItWillThrowIfNotTypeAreSupported(string $propertyName): void
    {
        $this->expectException(MappingFailed::class);

        $class = new class () {
            public DateTimeImmutable $dateTimeImmutable;
            public DateTime $dateTime;
            public DateTimeInterface $dateTimeInterface;
            public MyDate $myDate;
            public ?DateTimeImmutable $nullableDateTimeImmutable = null;
            public ?DateTime $nullableDateTime = null;
            public ?DateTimeInterface $nullableDateTimeInterface = null;
            public ?MyDate $nullableMyDate = null;
            public ?MyDateInterface $myDateInterface = null;
            public mixed $mixed;
            public ?bool $nullableBool = null;
            public DateTimeInterface|string|null $unionType = null;
            public float|int $invalidUnionType;
            public Countable&DateTimeInterface $intersectionType;
        };

        $reflectionProperty = new ReflectionProperty($class::class, $propertyName);

        new CastToDate($reflectionProperty);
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

interface MyDateInterface extends DateTimeInterface
{
}

class MyDate extends DateTimeImmutable implements MyDateInterface
{
}
