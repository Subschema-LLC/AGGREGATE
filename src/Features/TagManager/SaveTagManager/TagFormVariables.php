<?php

declare(strict_types=1);

namespace App\Features\TagManager\SaveTagManager;

use App\Entities\TagManager\TagVariableDefaults;
use App\Entities\TagManager\TagVariables;

/**
 * Extracts and validates variable rows from the tag manager form: each row's
 * alias and data path, and the default typed in its Default box, if any.
 */
final class TagFormVariables
{
    /**
     * @param mixed $rows
     * @return array{0: array<string, string>, 1: array<string, string|int|float|bool|null>}
     */
    public static function extract(mixed $rows): array
    {
        if (!is_array($rows) || !array_is_list($rows)
            || count($rows) > TagVariables::MAX_VARIABLES
        ) {
            throw new \InvalidArgumentException(
                'Variables must be a list of aliases and data paths.',
            );
        }
        $variables = [];
        $defaults = [];
        foreach ($rows as $row) {
            if (!is_array($row)
                || array_diff(array_keys($row), ['alias', 'path', 'default', 'remove']) !== []
                || !is_string($row['alias'] ?? null) || !is_string($row['path'] ?? null)
                || !is_string($row['default'] ?? '')
                || (array_key_exists('remove', $row) && $row['remove'] !== '1')
            ) {
                throw new \InvalidArgumentException(
                    'Each variable needs an alias and a data path.',
                );
            }
            if (($row['remove'] ?? null) === '1'
                || ($row['alias'] === '' && $row['path'] === '')
            ) {
                continue;
            }
            if (array_key_exists($row['alias'], $variables)) {
                throw new \InvalidArgumentException('Each variable alias must be unique.');
            }
            $variables[$row['alias']] = $row['path'];
            [$hasDefault, $default] = TagVariableDefaults::fromField($row['default'] ?? '');
            if ($hasDefault) {
                $defaults[$row['alias']] = $default;
            }
        }

        return [$variables, $defaults];
    }
}
