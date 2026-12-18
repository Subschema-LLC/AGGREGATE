<?php

declare(strict_types=1);

namespace App\Entities\TagManager;

/**
 * Default values for declared tag variables. A default stands in only when a
 * variable's path has no single value, so a pushed null stays null.
 */
final class TagVariableDefaults
{
    public const MAX_TEXT_BYTES = 500;
    private const MAX_SAFE_INTEGER = 9007199254740991;

    /**
     * @param array<string, string> $variables
     * @return array<string, string|int|float|bool|null>
     */
    public static function validate(mixed $defaults, array $variables): array
    {
        if (!is_array($defaults) || ($defaults !== [] && array_is_list($defaults))) {
            throw new \InvalidArgumentException(
                'tag_manager.variable_defaults must map variable aliases to values.',
            );
        }
        foreach ($defaults as $alias => $value) {
            if (!is_string($alias) || !array_key_exists($alias, $variables)) {
                throw new \InvalidArgumentException(
                    'Each variable default must name a variable declared under variables.',
                );
            }
            if (!self::allowed($value)) {
                throw new \InvalidArgumentException(sprintf(
                    'The default for variable "%s" must be text of up to %d bytes, '
                    .'a number, true, false or null.',
                    $alias,
                    self::MAX_TEXT_BYTES,
                ));
            }
        }

        return $defaults;
    }

    /**
     * Reads the dashboard's Default box. Blank means no default; a JSON
     * scalar such as null, true, 12 or "text" keeps its type; anything else
     * is the text as typed.
     *
     * @return array{0: bool, 1: string|int|float|bool|null}
     */
    public static function fromField(string $field): array
    {
        if (trim($field) === '') {
            return [false, null];
        }
        try {
            $decoded = json_decode(trim($field), false, 2, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            return [true, $field];
        }

        return is_array($decoded) || is_object($decoded) ? [true, $field] : [true, $decoded];
    }

    /** Writes a default back into the Default box so that fromField() reads the same value. */
    public static function toField(string|int|float|bool|null $value): string
    {
        if (is_string($value) && trim($value) !== ''
            && self::fromField($value) === [true, $value]
        ) {
            return $value;
        }

        return (string) json_encode(
            $value,
            JSON_PRESERVE_ZERO_FRACTION | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE,
        );
    }

    private static function allowed(mixed $value): bool
    {
        return $value === null || is_bool($value)
            || (is_string($value) && strlen($value) <= self::MAX_TEXT_BYTES
                && preg_match('//u', $value) === 1)
            || (is_int($value) && abs($value) <= self::MAX_SAFE_INTEGER)
            || (is_float($value) && is_finite($value));
    }
}
