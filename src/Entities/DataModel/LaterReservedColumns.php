<?php

declare(strict_types=1);

namespace App\Entities\DataModel;

/**
 * Built-in column names added after data models could already use them for a
 * reporting column of their own. A new model cannot take one. A saved model
 * that has one keeps collecting the property, only without its reporting
 * column: refusing the whole model would stop the website's collection.
 */
final class LaterReservedColumns
{
    private const NAMES = ['tracking_source'];
    private const SETTINGS = ['column', 'numeric_column'];

    /** The saved properties without a reporting column of a name reserved since. */
    public static function without(mixed $properties): mixed
    {
        foreach (self::affected($properties) as $property) {
            foreach (self::SETTINGS as $setting) {
                if (in_array($properties[$property][$setting] ?? null, self::NAMES, true)) {
                    unset($properties[$property][$setting]);
                }
            }
        }

        return $properties;
    }

    /**
     * What to tell the site owner, or null when no property is affected.
     */
    public static function notice(mixed $properties): ?string
    {
        $affected = self::affected($properties);

        return $affected === [] ? null : sprintf(
            'The reporting column of %s has a name Aggregate now uses itself (%s), so '
            .'the views leave it out. The property is still collected. Give it another '
            .'column name on the Data model page, then run '
            .'php bin/console app:analytics:views:regenerate --force.',
            implode(', ', $affected),
            implode(', ', self::NAMES),
        );
    }

    /** @return list<string> the properties whose reporting column has a name reserved since */
    private static function affected(mixed $properties): array
    {
        $affected = [];
        foreach (is_array($properties) ? $properties : [] as $property => $definition) {
            foreach (is_array($definition) ? self::SETTINGS : [] as $setting) {
                if (in_array($definition[$setting] ?? null, self::NAMES, true)) {
                    $affected[] = (string) $property;
                    break;
                }
            }
        }

        return $affected;
    }
}
