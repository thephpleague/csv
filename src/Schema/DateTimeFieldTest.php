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

use DateTime;
use DateTimeImmutable;
use DateTimeInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(DateTimeField::class)]
final class DateTimeFieldTest extends TestCase
{
    private DateTimeField $field;

    protected function setUp(): void
    {
        $this->field = new DateTimeField('Y-m-d');
    }

    public function testParseUsesNativeConstructorWhenFormatIsEmpty(): void
    {
        $result = $this->field->parse('2024-01-01');

        self::assertInstanceOf(DateTimeImmutable::class, $result);
        self::assertSame('2024-01-01', $result->format('Y-m-d'));
    }

    public function testParseUsesCreateFromFormatWhenFormatIsProvided(): void
    {
        $field = new DateTimeField('d-m-Y');
        $result = $field->parse('01-01-2024');

        self::assertInstanceOf(DateTimeImmutable::class, $result);
        self::assertSame('2024-01-01', $result->format('Y-m-d'));
    }

    public function testItAcceptsDateTimeInterfaceAndNormalizesToImmutable(): void
    {
        $input = new DateTime('2024-01-01');

        $result = $this->field->parse($input);

        self::assertInstanceOf(DateTimeImmutable::class, $result);
        self::assertSame('2024-01-01', $result->format('Y-m-d'));
    }

    public function testItReturnsNullForInvalidValues(): void
    {
        self::assertNull($this->field->parse(''));
        self::assertNull($this->field->parse('   '));
        self::assertNull($this->field->parse('invalid-date'));
        self::assertNull($this->field->parse([]));
        self::assertNull($this->field->parse(123));
    }

    public function testItParsesIntegersLikeStrings(): void
    {
        $timestamp = DateTimeField::timestamp();

        self::assertSame('2025-12-27 01:46:40', $timestamp->parse(1766800000)?->format('Y-m-d H:i:s'));
        self::assertSame('1970-01-01 00:00:00', $timestamp->parse(0)?->format('Y-m-d H:i:s'));
        self::assertSame('1969-12-31 00:00:00', $timestamp->parse(-86400)?->format('Y-m-d H:i:s'));
        self::assertSame('2025-12-27', (new DateTimeField('!Ymd'))->parse(20251227)?->format('Y-m-d'));

        self::assertNull($timestamp->parse(1766800000.0));
        self::assertNull($timestamp->parse(true));
    }

    public function testItRequiresFourDigitsForAFullYear(): void
    {
        $field = new DateTimeField('!d/m/Y');

        self::assertNull($field->parse('31/12/26'));
        self::assertNull($field->parse('31/12/226'));
        self::assertNull((new DateTimeField('!d.m.Y'))->parse('1.2.3'));
        self::assertNull((new DateTimeField('!Y-m-d'))->parse('12-10-15'));
        self::assertSame('2026-12-31', $field->parse('31/12/2026')?->format('Y-m-d'));
        self::assertSame('0026-12-31', $field->parse('31/12/0026')?->format('Y-m-d'));

        self::assertSame('2026-12-31', (new DateTimeField('!d/m/y'))->parse('31/12/26')?->format('Y-m-d'));
        self::assertSame('2026-12-31', (new DateTimeField('!\\Yd/m/y'))->parse('Y31/12/26')?->format('Y-m-d'));
    }

    public function test_it_can_return_another_implementing_datetime_interface(): void
    {
        $field = new DateTimeField('Y-m-d', outputClass: MyDate::class);
        $result = $field->parse('2024-01-01');

        self::assertInstanceOf(MyDate::class, $result);
        self::assertSame('2024-01-01', $result->format('Y-m-d'));
        self::assertSame(MyDate::class, $field->metadata()->get('class'));
        self::assertSame('Y-m-d', $field->metadata()->get('format'));
        self::assertSame('UTC', $field->metadata()->get('timezone'));
        self::assertSame('datetime(format=Y-m-d,timezone=UTC)', $field->name());
    }

    public function test_it_uses_a_simpler_representation_for_timestamp(): void
    {
        self::assertSame('datetime(format=timestamp,timezone=UTC)', DateTimeField::timestamp()->name());
    }
}

interface MyDateInterface extends DateTimeInterface
{
}

class MyDate extends DateTimeImmutable implements MyDateInterface
{
}
