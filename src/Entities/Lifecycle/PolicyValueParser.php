<?php

declare(strict_types=1);

namespace App\Entities\Lifecycle;

/**
 * Pure boolean and bounded-integer parsing for data lifecycle YAML settings.
 */
final class PolicyValueParser
{
    public static function boolean(mixed $value, string $key): bool
    {
        if (is_bool($value)) {
            return $value;
        }
        if (is_int($value) && ($value === 0 || $value === 1)) {
            return $value === 1;
        }
        if (is_string($value)) {
            $value = strtolower(trim($value));
            if (in_array($value, ['1', 'true', 'yes', 'on'], true)) {
                return true;
            }
            if (in_array($value, ['0', 'false', 'no', 'off'], true)) {
                return false;
            }
        }

        throw new \InvalidArgumentException(sprintf(
            '%s must be a boolean (true/false, yes/no, on/off, or 1/0).',
            $key,
        ));
    }

    public static function integer(mixed $value, string $key, int $minimum, int $maximum): int
    {
        if (is_int($value)) {
            $integer = $value;
        } elseif (is_string($value) && preg_match('/^[0-9]+$/D', trim($value)) === 1) {
            $integer = (int) trim($value);
        } else {
            throw new \InvalidArgumentException(sprintf('%s must be a whole number.', $key));
        }

        if ($integer < $minimum || $integer > $maximum) {
            throw new \InvalidArgumentException(sprintf(
                '%s must be between %d and %d.',
                $key,
                $minimum,
                $maximum,
            ));
        }

        return $integer;
    }
}
