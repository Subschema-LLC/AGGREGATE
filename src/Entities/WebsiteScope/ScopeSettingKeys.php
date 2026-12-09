<?php

declare(strict_types=1);

namespace App\Entities\WebsiteScope;

/**
 * The settings a website or website group may set for itself.
 *
 * Everything else, such as branding, retention, reporting views and users,
 * belongs to the whole installation. A scope file holds only the keys it
 * sets; a key it leaves out follows the broader scope.
 */
final class ScopeSettingKeys
{
    /** Collection controls, by the section of the page that shows them. */
    public const COLLECTION_SECTIONS = [
        'profile' => ['collection_profile'],
        'tracking' => ['anonymous_tracking_enabled', 'anonymous_excluded_paths'],
        'geography' => [
            'anonymous_geo_enabled',
            'anonymous_geo_level',
            'anonymous_geo_database_path',
        ],
        'consent' => ['google_consent_mode'],
        'bots' => ['bot_traffic', 'bot_user_agents'],
    ];

    /** The data model's settings. */
    public const MODEL = [
        'custom_data_properties',
        'query_parameter_mappings',
        'page_sequence_enabled',
        'page_sequence_method',
        'query_parameter_persistence',
    ];

    /**
     * @return list<string>
     */
    public static function collection(): array
    {
        $keys = [];
        foreach (self::COLLECTION_SECTIONS as $section) {
            array_push($keys, ...$section);
        }

        return $keys;
    }

    /**
     * @return list<string>
     */
    public static function all(): array
    {
        return [...self::MODEL, ...self::collection()];
    }

    public static function isScopeSetting(string $key): bool
    {
        return in_array($key, self::all(), true);
    }

    /** The collection section that holds this key, or null for a model or unknown key. */
    public static function sectionOf(string $key): ?string
    {
        foreach (self::COLLECTION_SECTIONS as $section => $keys) {
            if (in_array($key, $keys, true)) {
                return $section;
            }
        }

        return null;
    }
}
