<?php

declare(strict_types=1);

namespace App\Features\ConsentManager\SaveConsentManager;

/**
 * Lists edited as text: one row per line, its columns separated by |, so a long
 * cookie list can be pasted in and never meets PHP's limit on form fields. A |
 * inside a value is written \|. Rows show and save in the same form.
 */
final class ConsentFormRows
{
    private const MAX_BYTES = 262144;

    /**
     * Each nonempty line's columns; a column left empty is left out.
     *
     * @param list<string> $columns
     * @return list<array<string, string>>
     */
    public static function parse(mixed $text, array $columns, string $name): array
    {
        $rows = [];
        foreach (self::lines($text, $name) as $number => $line) {
            $cells = array_map(
                static fn (string $cell): string => trim(str_replace('\|', '|', $cell)),
                preg_split('/(?<!\\\\)\|/', $line) ?: [],
            );
            if (count($cells) > count($columns)) {
                throw new \InvalidArgumentException(
                    'Row '.($number + 1).' of the '.$name.' has more than '.count($columns)
                    .' columns: '.implode(' | ', $columns).'. Nothing was saved.',
                );
            }
            $rows[] = array_filter(
                array_combine(array_slice($columns, 0, count($cells)), $cells),
                static fn (string $cell): bool => $cell !== '',
            );
        }

        return $rows;
    }

    /**
     * @param list<array<string, string>> $rows
     * @param list<string>                $columns
     */
    public static function format(array $rows, array $columns): string
    {
        return implode("\n", array_map(static function (array $row) use ($columns): string {
            $cells = array_map(
                static fn (string $column): string => str_replace('|', '\|', $row[$column] ?? ''),
                $columns,
            );

            return rtrim(implode(' | ', $cells), ' |');
        }, $rows));
    }

    /** @return list<string> */
    public static function lines(mixed $text, string $name): array
    {
        if (!is_string($text) || strlen($text) > self::MAX_BYTES) {
            throw new \InvalidArgumentException(
                'The '.$name.' must be text, one entry per line. Nothing was saved.',
            );
        }

        return self::entries('/\R/', $text);
    }

    /** @return list<string> */
    public static function entries(string $separator, string $text): array
    {
        return array_values(array_filter(
            array_map('trim', preg_split($separator, $text) ?: []),
            static fn (string $entry): bool => $entry !== '',
        ));
    }
}
