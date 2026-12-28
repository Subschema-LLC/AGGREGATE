<?php

declare(strict_types=1);

namespace App\Entities\ConsentManager;

/**
 * The cookies and similar storage a website uses, kept by hand
 * (consent_manager.declaration). The banner shows them in its tracker list and,
 * as a table, in any element with data-aggregate-cookie-declaration. Nothing
 * scans the website, so the declaration is as complete as its rows. CHECK's
 * declaration setting takes the same rows.
 */
final class ConsentCookieDeclaration
{
    public const KEYS = ['name', 'provider', 'category', 'purpose', 'duration'];
    public const MAX_ROWS = 100;

    /**
     * @return list<array{name: string, provider: string, category: string,
     *     purpose: string, duration: string}>
     */
    public static function validate(mixed $rows, string $path): array
    {
        if (!is_array($rows) || !array_is_list($rows) || count($rows) > self::MAX_ROWS) {
            throw new \InvalidArgumentException(
                $path.' must be a list of at most '.self::MAX_ROWS.' rows.',
            );
        }
        $result = [];
        foreach ($rows as $index => $row) {
            $at = $path.'['.$index.']';
            if (!is_array($row) || array_diff(array_keys($row), self::KEYS) !== []
                || array_diff(self::KEYS, array_keys($row)) !== []
            ) {
                throw new \InvalidArgumentException(
                    $at.' must have exactly '.implode(', ', self::KEYS).'.',
                );
            }
            $result[] = [
                'name' => ConsentText::wording($row['name'], 120, $at.'.name'),
                'provider' => ConsentText::wording($row['provider'], 120, $at.'.provider'),
                'category' => ConsentTrackers::category($row['category'], $at.'.category'),
                'purpose' => ConsentText::wording($row['purpose'], 1000, $at.'.purpose'),
                'duration' => ConsentText::wording($row['duration'], 120, $at.'.duration'),
            ];
        }

        return $result;
    }
}
