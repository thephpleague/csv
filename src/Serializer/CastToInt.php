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

use ReflectionParameter;
use ReflectionProperty;

use function array_column;
use function filter_var;
use function in_array;
use function is_scalar;
use function preg_match;

use const FILTER_VALIDATE_FLOAT;
use const FILTER_VALIDATE_INT;

/**
 * @implements TypeCasting<int|float|null>
 */
final class CastToInt implements TypeCasting
{
    private readonly bool $isNullable;
    private readonly bool $supportsFloat;
    private ?int $default = null;
    private readonly TypeCastingInfo $info;

    public function __construct(ReflectionProperty|ReflectionParameter $reflectionProperty)
    {
        [$this->isNullable, $this->supportsFloat] = $this->init($reflectionProperty);
        $this->info = TypeCastingInfo::fromAccessor($reflectionProperty);
    }

    public function info(): TypeCastingInfo
    {
        return $this->info;
    }

    public function setOptions(
        ?int $default = null,
        bool $emptyStringAsNull = false,
    ): void {
        $this->default = $default;
    }

    /**
     * @throws TypeCastingFailed
     */
    public function toVariable(mixed $value): int|float|null
    {
        if (null === $value) {
            return $this->isNullable ? $this->default : throw TypeCastingFailed::dueToNotNullableType('integer', info: $this->info);
        }

        is_scalar($value) || throw TypeCastingFailed::dueToInvalidValue($value, Type::Int->value, info: $this->info);

        $number = filter_var($value, FILTER_VALIDATE_INT);
        // whole numbers which are not valid integers, like 007 or 9400111899223197428490, would lose digits as floats
        if (false === $number && $this->supportsFloat && 1 !== preg_match('/^\s*[+-]?\d+\s*$/', (string) $value)) {
            $number = filter_var($value, FILTER_VALIDATE_FLOAT);
        }

        return false !== $number ? $number : throw TypeCastingFailed::dueToInvalidValue($value, Type::Int->value, info: $this->info);
    }

    /**
     * @return array{0:bool, 1:bool}
     */
    private function init(ReflectionProperty|ReflectionParameter $reflectionProperty): array
    {
        if (null === $reflectionProperty->getType()) {
            return [true, false];
        }

        $type = null;
        $isNullable = false;
        $foundTypes = Type::list($reflectionProperty);
        foreach ($foundTypes as $found) {
            if (!$isNullable && $found[1]->allowsNull()) {
                $isNullable = true;
            }

            if (null === $type && $found[0]->isOneOf(Type::Mixed, Type::Int, Type::Float)) {
                $type = $found;
            }
        }

        null !== $type || throw throw MappingFailed::dueToTypeCastingUnsupportedType($reflectionProperty, $this, 'int', 'float', 'null', 'mixed');

        // PHP always lists `int` before `float`, so this class also has to cast the floats of an `int|float` type
        $types = array_column($foundTypes, 0);

        return [$isNullable, in_array(Type::Int, $types, true) && in_array(Type::Float, $types, true)];
    }
}
