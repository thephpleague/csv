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

use function filter_var;
use function is_bool;

use const FILTER_NULL_ON_FAILURE;

/**
 * @implements TypeCasting<?bool>
 */
final class CastToBool implements TypeCasting
{
    private readonly bool $isNullable;
    private readonly Type $type;
    private readonly TypeCastingInfo $info;
    private ?bool $default = null;

    public function __construct(ReflectionProperty|ReflectionParameter $reflectionProperty)
    {
        [$this->type, $this->isNullable] = $this->init($reflectionProperty);
        $this->info = TypeCastingInfo::fromAccessor($reflectionProperty);
    }

    public function setOptions(
        ?bool $default = null,
        bool $emptyStringAsNull = false,
    ): void {
        $this->default = $default;
    }

    public function info(): TypeCastingInfo
    {
        return $this->info;
    }

    /**
     * @throws TypeCastingFailed
     */
    public function toVariable(mixed $value): ?bool
    {
        if (is_bool($value)) {
            return match (true) {
                Type::True->equals($this->type) && true !== $value,
                    Type::False->equals($this->type) && false !== $value => throw TypeCastingFailed::dueToInvalidValue(
                    value: $value,
                    type: $this->type->value,
                    info: $this->info,
                ),
                default => $value,
            };
        }

        if (null !== $value) {
            $filtered = filter_var($value, Type::Bool->filterFlag(), FILTER_NULL_ON_FAILURE);
            $value = null !== $filtered ? $filtered : throw TypeCastingFailed::dueToInvalidValue(
                value: $value,
                type: $this->type->value,
                info: $this->info,
            );
        }

        $returnValue = match (true) {
            is_bool($value) => $value,
            $this->isNullable => $this->default,
            default => throw TypeCastingFailed::dueToNotNullableType('boolean', info: $this->info),
        };

        return match (true) {
            null === $returnValue => $this->default,
            Type::True->equals($this->type) && true !== $returnValue,
                Type::False->equals($this->type) && false !== $returnValue => throw TypeCastingFailed::dueToInvalidValue(
                value: $value,
                type: $this->type->value,
                info: $this->info,
            ),
            default => $returnValue,
        };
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

            if (null === $type && $found[0]->isOneOf(Type::Mixed, Type::Bool, Type::True, Type::False)) {
                $type = $found;
            }
        }

        if (null === $type) {
            throw MappingFailed::dueToTypeCastingUnsupportedType($reflectionProperty, $this, 'bool', 'mixed');
        }

        return [$type[0], $isNullable];
    }
}
