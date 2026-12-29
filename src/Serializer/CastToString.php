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

use function is_float;
use function is_int;
use function is_string;

/**
 * @implements TypeCasting<?string>
 */
final class CastToString implements TypeCasting
{
    private readonly bool $isNullable;
    private readonly Type $type;
    private ?string $default = null;
    private readonly TypeCastingInfo $variableName;

    public function __construct(ReflectionProperty|ReflectionParameter $reflectionProperty)
    {
        [$this->type, $this->isNullable] = $this->init($reflectionProperty);
        $this->variableName = TypeCastingInfo::fromAccessor($reflectionProperty);
    }

    public function info(): TypeCastingInfo
    {
        return $this->variableName;
    }

    public function setOptions(
        ?string $default = null,
        bool $emptyStringAsNull = false,
    ): void {
        $this->default = $default;
    }

    /**
     * @throws TypeCastingFailed
     */
    public function toVariable(mixed $value): ?string
    {
        $result = match (true) {
            is_string($value) => $value,
            is_int($value) || is_float($value) => (string) $value,
            null === $value => $this->isNullable ? $this->default : throw TypeCastingFailed::dueToNotNullableType($this->type->value, info: $this->variableName),
            default => throw TypeCastingFailed::dueToInvalidValue($value, $this->type->value, info: $this->variableName),
        };

        if (Type::Null === $this->type && null !== $result) {
            $debugValue = match (true) {
                null === $value => 'null',
                '' === $value => 'empty string',
                default => $value,
            };

            throw TypeCastingFailed::dueToInvalidValue($debugValue, $this->type->value, info: $this->variableName);
        }

        return $result;
    }

    /**
     * @return array{0:Type, 1:bool}
     */
    private function init(ReflectionProperty|ReflectionParameter $reflectionProperty): array
    {
        if (null === $reflectionProperty->getType()) {
            return [Type::Mixed, true];
        }

        $type = null;
        $isNullable = false;
        foreach (Type::list($reflectionProperty) as $found) {
            if (!$isNullable && $found[1]->allowsNull()) {
                $isNullable = true;
            }

            if (null === $type && $found[0]->isOneOf(Type::String, Type::Mixed, Type::Null)) {
                $type = $found;
            }
        }

        null !== $type || throw throw MappingFailed::dueToTypeCastingUnsupportedType($reflectionProperty, $this, 'string', 'mixed', 'null');

        return [$type[0], $isNullable];
    }
}
