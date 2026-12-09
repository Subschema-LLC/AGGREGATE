<?php

declare(strict_types=1);

namespace App\Entities\WebsiteScope;

/**
 * Whether two values of a data model setting mean the same thing. The order
 * of properties or mappings does not matter, and neither does a property
 * definition that leaves out the scalar type or an empty numeric column.
 */
final class ModelComparison
{
    public static function same(mixed $a, mixed $b): bool
    {
        return self::canonical($a) === self::canonical($b);
    }

    private static function canonical(mixed $value): mixed
    {
        if (!is_array($value)) {
            return $value;
        }
        if (($value['type'] ?? null) === 'scalar') {
            unset($value['type']);
        }
        if (($value['numeric_column'] ?? null) === '') {
            unset($value['numeric_column']);
        }
        $value = array_map(self::canonical(...), $value);
        if (!array_is_list($value)) {
            ksort($value);
        }

        return $value;
    }
}
