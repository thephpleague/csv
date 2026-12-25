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

use DateTimeImmutable;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(TimeField::class)]
final class TimeFieldTest extends TestCase
{
    public function test_hours_constructor_parses_correctly(): void
    {
        $field = TimeField::hours();

        self::assertSame('time(precision=hours,padding=padded,separator=:)', $field->name());

        self::assertSame('10:00:00', $field->parse('10'));
        self::assertSame('23:00:00', $field->parse('23'));
    }

    public function test_minutes_constructor_parses_correctly(): void
    {
        $field = TimeField::minutes(separator: '.');

        self::assertSame('time(precision=hours_minutes,padding=padded,separator=.)', $field->name());

        self::assertSame('10.30.00', $field->parse('10.30'));
        self::assertSame('23.59.00', $field->parse('23.59'));
    }

    public function test_seconds_constructor_parses_correctly(): void
    {
        $field = TimeField::seconds();

        self::assertSame('time(precision=hours_minutes_seconds,padding=padded,separator=:)', $field->name());

        self::assertSame('10:30:45', $field->parse('10:30:45'));
        self::assertSame('00:00:00', $field->parse('00:00:00'));
    }

    public function test_invalid_string_returns_null(): void
    {
        $field = TimeField::seconds();

        self::assertNull($field->parse(''));
        self::assertNull($field->parse('   '));
        self::assertNull($field->parse('invalid'));
    }

    public function test_non_string_returns_null(): void
    {
        $field = TimeField::seconds();

        self::assertNull($field->parse(null));
        self::assertNull($field->parse(123));
        self::assertNull($field->parse([]));
    }

    public function test_seconds_precision_rejects_invalid_time(): void
    {
        $field = TimeField::seconds();

        self::assertNull($field->parse('25:00:00')); // invalid hour
        self::assertNull($field->parse('10:70:00')); // invalid minute
        self::assertNull($field->parse('10:00:90')); // invalid second
    }

    public function test_minutes_precision_rejects_seconds_input(): void
    {
        $field = TimeField::minutes();

        self::assertNull($field->parse('10:30:45')); // too precise
    }

    public function test_hours_precision_rejects_minutes_input(): void
    {
        $field = TimeField::hours();

        self::assertNull($field->parse('10:30')); // too precise
        self::assertNull($field->parse('10:30:45'));
    }

    public function test_output_is_always_normalized_to_his(): void
    {
        $field = TimeField::seconds(padding: TimePadding::Unpadded);

        self::assertSame('01:02:03', $field->parse('1:2:3'));
    }

    public function test_metadata_contains_format(): void
    {
        $field = TimeField::seconds();

        self::assertSame([], $field->metadata()->all());
    }

    public function test_name_contains_format(): void
    {
        self::assertSame(
            'time(precision=hours_minutes_seconds,padding=padded,separator=:)',
            TimeField::seconds()->name()
        );

        self::assertSame(
            'time(precision=hours_minutes,padding=padded,separator=:)',
            TimeField::minutes()->name()
        );

        self::assertSame(
            'time(precision=hours,padding=padded,separator=:)',
            TimeField::hours()->name()
        );
    }

    public function test_separator_is_matched_literally(): void
    {
        self::assertNull(TimeField::minutes(separator: '.')->parse('10x30'));
        self::assertSame('10/30/00', TimeField::minutes(separator: '/')->parse('10/30'));
    }

    #[DataProvider('separatorProvider')]
    public function test_separator_is_used_with_a_datetime_object(string $separator, string $expected): void
    {
        $field = TimeField::seconds(separator: $separator);

        self::assertSame($expected, $field->parse(new DateTimeImmutable('2025-01-02 10:20:30')));
        self::assertSame($expected, $field->parse($expected));
    }

    /**
     * @return iterable<string, array{separator: string, expected: string}>
     */
    public static function separatorProvider(): iterable
    {
        yield 'default separator' => ['separator' => ':', 'expected' => '10:20:30'];
        yield 'other separator' => ['separator' => '-', 'expected' => '10-20-30'];
        yield 'separator that is a date format character' => ['separator' => 'h', 'expected' => '10h20h30'];
    }
}
