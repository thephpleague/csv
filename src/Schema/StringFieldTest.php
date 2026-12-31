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

use League\Csv\Buffer;
use League\Csv\Reader;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use stdClass;

#[CoversClass(StructuredStringConstraint::class)]
#[CoversClass(StringLengthConstraint::class)]
#[CoversClass(StringField::class)]
final class StringFieldTest extends TestCase
{
    private StringField $field;

    protected function setUp(): void
    {
        $this->field = new StringField();
    }

    // --------------------------------------------------------
    // parse()
    // --------------------------------------------------------

    public static function provideParseValues(): array
    {
        return [
            ['hello', 'hello'],
            [' world ', ' world '],
            ['', null],
            ['123', '123'],
            [123, '123'],
            [0, '0'],
            [12.5, '12.5'],
            [2.0, '2'],
            [0.3, '0.3'],
            [0.1 + 0.2, '0.30000000000000004'],
        ];
    }

    #[DataProvider('provideParseValues')]
    public function testParse(mixed $input, ?string $expected): void
    {
        self::assertSame($expected, $this->field->parse($input));
    }

    public static function provideInvalidParseValues(): array
    {
        return [
            [INF],
            [NAN],
            [true],
            [false],
            [null],
            [[]],
            [new stdClass()],
        ];
    }

    #[DataProvider('provideInvalidParseValues')]
    public function testParseReturnsNullForValuesThatAreNeitherStringsNorNumbers(mixed $input): void
    {
        self::assertNull($this->field->parse($input));
    }

    public function testItAppliesTheConstraintToNumbers(): void
    {
        $field = StringField::fixed(5);

        self::assertSame('90210', $field->parse(90210));
        self::assertNull($field->parse(902));
        self::assertSame(1, $field->evaluate(90210));
        self::assertSame(-1, $field->evaluate(902));
    }

    public function testInferredStringColumnKeepsItsNumbers(): void
    {
        $buffer = new Buffer(['reference']);
        $buffer->insert(['A-1'], ['B-2'], [77], [1.5]);

        self::assertSame(
            [['reference' => 'A-1'], ['reference' => 'B-2'], ['reference' => '77'], ['reference' => '1.5']],
            iterator_to_array($buffer->inferRecords())
        );
    }

    // --------------------------------------------------------
    // evaluate()
    // --------------------------------------------------------

    public static function provideEvaluateValues(): array
    {
        return [
            ['hello', 1],
            ['', 1],
            ['123', 1],

            [123, 0],
            [12.5, 0],
            [true, 0],
            [false, 0],
            [null, 0],
            [[], 0],
        ];
    }

    #[DataProvider('provideEvaluateValues')]
    public function testEvaluate(mixed $input, int $expected): void
    {
        self::assertSame($expected, $this->field->evaluate($input));
    }

    // --------------------------------------------------------
    // type()
    // --------------------------------------------------------

    public function testTypeIsString(): void
    {
        self::assertSame(FieldType::String, $this->field->type());
    }

    // --------------------------------------------------------
    // confidenceThreshold()
    // --------------------------------------------------------

    public function testConfidenceThresholdIsZero(): void
    {
        self::assertSame(0.0, $this->field->confidenceThreshold());
    }

    public function test_metadata_contains_expected_structure(): void
    {
        $field = new StringField();

        self::assertTrue($field->metadata()->isEmpty());
    }

    public function test_max_length_constraint_applied(): void
    {
        $field = StringField::max(3);

        self::assertSame('string[,3]', $field->name());
        self::assertNull($field->parse(null));
        self::assertNull($field->parse('abcdef'));
        self::assertSame('a', $field->parse('a'));
        self::assertSame('ab', $field->parse('ab'));
        self::assertSame('abc', $field->parse('abc'));
    }

    public function test_fixed_length_constraint_applied(): void
    {
        $field = StringField::fixed(3);

        self::assertSame('string[3]', $field->name());
        self::assertNull($field->parse(null));
        self::assertNull($field->parse('abcdef'));
        self::assertNull($field->parse('a'));
        self::assertNull($field->parse('ab'));
        self::assertSame('abc', $field->parse('abc'));
    }

    public function test_min_length_constraint_applied(): void
    {
        $field = StringField::min(3);

        self::assertSame('string[3,]', $field->name());
        self::assertNull($field->parse(null));
        self::assertNull($field->parse('a'));
        self::assertNull($field->parse('ab'));
        self::assertSame('abc', $field->parse('abc'));
        self::assertSame('abcdef', $field->parse('abcdef'));
    }

    // --------------------------------------------------------
    // Factory constructors
    // --------------------------------------------------------

    public function testUuidFactoryCreatesValidStrategy(): void
    {
        $field = StringField::uuid();

        self::assertSame(FieldType::String, $field->type());
        self::assertSame('string(uuid)', $field->name());
        self::assertSame(0.8, $field->confidenceThreshold());
    }

    #[DataProvider('uuidProvider')]
    public function testUuidAcceptsEveryVersion(string $uuid, ?string $expected): void
    {
        self::assertSame($expected, StringField::uuid()->parse($uuid));
    }

    /**
     * The valid UUIDs are the examples of the RFC 9562.
     *
     * @return iterable<string, array{uuid: string, expected: ?string}>
     */
    public static function uuidProvider(): iterable
    {
        yield 'version 1' => ['uuid' => 'C232AB00-9414-11EC-B3C8-9F6BDECED846', 'expected' => 'C232AB00-9414-11EC-B3C8-9F6BDECED846'];
        yield 'version 4' => ['uuid' => '919108f7-52d1-4320-9bac-f847db4148a8', 'expected' => '919108f7-52d1-4320-9bac-f847db4148a8'];
        yield 'version 6' => ['uuid' => '1EC9414C-232A-6B00-B3C8-9F6BDECED846', 'expected' => '1EC9414C-232A-6B00-B3C8-9F6BDECED846'];
        yield 'version 7' => ['uuid' => '017F22E2-79B0-7CC3-98C4-DC0C0C07398F', 'expected' => '017F22E2-79B0-7CC3-98C4-DC0C0C07398F'];
        yield 'version 8' => ['uuid' => '2489E9AD-2EE2-8E00-8EC9-32D5F69181C0', 'expected' => '2489E9AD-2EE2-8E00-8EC9-32D5F69181C0'];
        yield 'unknown version' => ['uuid' => '017f22e2-79b0-9cc3-98c4-dc0c0c07398f', 'expected' => null];
        yield 'unknown variant' => ['uuid' => '017f22e2-79b0-7cc3-18c4-dc0c0c07398f', 'expected' => null];
    }

    public function testUlidFactoryCreatesValidStrategy(): void
    {
        $field = StringField::ulid();

        self::assertSame('string(ulid)', $field->name());
    }

    #[DataProvider('ulidProvider')]
    public function testUlidRejectsValuesAbove128Bits(string $ulid, ?string $expected): void
    {
        self::assertSame($expected, StringField::ulid()->parse($ulid));
    }

    /**
     * @see https://github.com/ulid/spec#overflow-errors-when-parsing-base32-strings
     *
     * @return iterable<string, array{ulid: string, expected: ?string}>
     */
    public static function ulidProvider(): iterable
    {
        yield 'upper case' => ['ulid' => '01ARZ3NDEKTSV4RRFFQ69G5FAV', 'expected' => '01ARZ3NDEKTSV4RRFFQ69G5FAV'];
        yield 'lower case' => ['ulid' => '01arz3ndektsv4rrffq69g5fav', 'expected' => '01arz3ndektsv4rrffq69g5fav'];
        yield 'largest ULID' => ['ulid' => '7ZZZZZZZZZZZZZZZZZZZZZZZZZ', 'expected' => '7ZZZZZZZZZZZZZZZZZZZZZZZZZ'];
        yield 'overflow' => ['ulid' => '80000000000000000000000000', 'expected' => null];
        yield 'overflow with a letter' => ['ulid' => 'ABCDEFGHJKMNPQRSTVWXYZ0123', 'expected' => null];
        yield 'letter outside of the alphabet' => ['ulid' => '01ARZ3NDEKTSV4RRFFQ69G5FAI', 'expected' => null];
    }

    public function testHexColorFactoryCreatesValidStrategy(): void
    {
        $field = StringField::hexColor();

        self::assertSame('string(hex_color)', $field->name());
    }

    public function testJwtTokenFactoryCreatesValidStrategy(): void
    {
        $field = StringField::jwtToken();

        self::assertSame('string(jwt_token)', $field->name());
    }

    #[DataProvider('jwtTokenProvider')]
    public function testJwtTokenRequiresAJsonHeader(string $token, ?string $expected): void
    {
        self::assertSame($expected, StringField::jwtToken()->parse($token));
    }

    /**
     * @return iterable<string, array{token: string, expected: ?string}>
     */
    public static function jwtTokenProvider(): iterable
    {
        $payload = '.eyJzdWIiOiIxIn0.c2ln';

        yield 'compact JSON header' => ['token' => 'eyJhbGciOiJIUzI1NiJ9'.$payload, 'expected' => 'eyJhbGciOiJIUzI1NiJ9'.$payload];
        yield 'header with a space after the brace' => ['token' => 'eyAiYWxnIjoiSFMyNTYifQ'.$payload, 'expected' => 'eyAiYWxnIjoiSFMyNTYifQ'.$payload];
        yield 'header with a new line after the brace' => ['token' => 'ewoiYWxnIjoiSFMyNTYifQ'.$payload, 'expected' => 'ewoiYWxnIjoiSFMyNTYifQ'.$payload];
        yield 'domain name' => ['token' => 'www.example.com', 'expected' => null];
        yield 'version number' => ['token' => '1.10.0', 'expected' => null];
        yield 'date' => ['token' => '31.12.2025', 'expected' => null];
        yield 'header in the wrong case' => ['token' => 'EYJHBGCIOIJIUZI1NIJ9'.$payload, 'expected' => null];
    }

    public function testValuesWithTwoDotsAreNotInferredAsJwtTokens(): void
    {
        $document = <<<CSV
site,release,born,token
www.example.com,25.13.1,31.12.2025,eyJhbGciOiJIUzI1NiJ9.eyJzdWIiOiIxIn0.c2ln
docs.example.com,25.14.0,24.12.2025,eyJhbGciOiJIUzI1NiJ9.eyJzdWIiOiIyIn0.c2ln
CSV;
        $inspector = Inspector::default()->appendFields(StringField::builtIns(), DateTimeField::common());

        self::assertSame([
            'site' => 'string',
            'release' => 'string',
            'born' => 'datetime(format=!d.m.Y,timezone=UTC)',
            'token' => 'string(jwt_token)',
        ], Reader::fromString($document)->setHeaderOffset(0)->inferSchema($inspector)->types());
    }
}
