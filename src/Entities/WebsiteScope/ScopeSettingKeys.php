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

    private const LABELS = [
        'collection_profile' => 'Collection profile',
        'anonymous_tracking_enabled' => 'Analytics collection',
        'anonymous_excluded_paths' => 'Excluded paths',
        'anonymous_geo_enabled' => 'Coarse geography',
        'anonymous_geo_level' => 'Stored geography level',
        'anonymous_geo_database_path' => 'Local GeoIP database path',
        'google_consent_mode' => 'Google Consent Mode signals',
        'bot_traffic' => 'Bot traffic',
        'bot_user_agents' => 'Additional bot User-Agent phrases',
        'custom_data_properties' => 'Custom properties',
        'query_parameter_mappings' => 'Query parameter mappings',
        'page_sequence_enabled' => 'Page depth',
        'page_sequence_method' => 'Page depth method',
        'query_parameter_persistence' => 'Query value persistence',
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

    /** The setting's name as the page shows it, or the key for an unknown one. */
    public static function label(string $key): string
    {
        return self::LABELS[$key] ?? $key;
    }

    /**
     * "Excluded paths and Bot traffic".
     *
     * @param list<string> $keys
     */
    public static function labels(array $keys): string
    {
        $names = array_map(self::label(...), $keys);
        $last = (string) array_pop($names);

        return $names === [] ? $last : implode(', ', $names).' and '.$last;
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
