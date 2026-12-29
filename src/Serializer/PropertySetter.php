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

use ReflectionException;
use ReflectionMethod;
use ReflectionProperty;

use function array_key_exists;
use function is_string;
use function trim;

/**
 * @internal
 */
final readonly class PropertySetter
{
    public function __construct(
        public ReflectionMethod|ReflectionProperty $accessor,
        public int $offset,
        public TypeCasting $cast,
        public bool $convertEmptyStringToNull,
        public bool $trimFieldValueBeforeCasting,
    ) {
    }

    /**
     * @throws ReflectionException
     * @throws TypeCastingFailed
     */
    public function __invoke(object $object, array $recordValues): void
    {
        if (!array_key_exists($this->offset, $recordValues)) {
            throw TypeCastingFailed::dueToUndefinedValue($this->offset, TypeCastingInfo::fromAccessor($this->accessor));
        }

        $value = $recordValues[$this->offset];
        if (is_string($value) && $this->trimFieldValueBeforeCasting) {
            $value = trim($value);
        }

        if ('' === $value && $this->convertEmptyStringToNull) {
            $value = null;
        }

        $value = $this->cast->toVariable($value);
        if ($this->accessor instanceof ReflectionMethod) {
            $this->accessor->invoke($object, $value);
        } else {
            $this->accessor->setValue($object, $value);
        }
    }
}
