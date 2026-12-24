<?php

declare(strict_types=1);

namespace App\Entities\ConsentManager;

/**
 * Trackers the operator lists by hand (consent_manager.trackers), such as the
 * tags in a Google Tag Manager container, which the banner cannot read for
 * itself. Listed only: nothing here loads or holds back a script. A row names a
 * built-in vendor, types its own name and category, or both; what the row types
 * wins over the vendor's name, category and policy link. CHECK's trackers
 * setting takes the same rows.
 */
final class ConsentTrackers
{
    public const KEYS = ['vendor', 'name', 'category', 'url'];
    public const MAX_TRACKERS = 100;
    /** The category of a tracker that waits for no choice. */
    public const NECESSARY = 'necessary';

    /** @return list<array<string, string>> */
    public static function validate(mixed $rows, string $path): array
    {
        if (!is_array($rows) || !array_is_list($rows) || count($rows) > self::MAX_TRACKERS) {
            throw new \InvalidArgumentException(
                $path.' must be a list of at most '.self::MAX_TRACKERS.' trackers.',
            );
        }
        $result = [];
        foreach ($rows as $index => $row) {
            $result[] = self::row($row, $path.'['.$index.']');
        }

        return $result;
    }

    /**
     * The rows with each vendor's values filled in where a row has none.
     *
     * @param list<array<string, string>> $rows
     * @return list<array<string, string>>
     */
    public static function resolved(array $rows): array
    {
        return array_map(static function (array $row): array {
            $vendor = ConsentTrackerVendors::VENDORS[$row['vendor'] ?? ''] ?? [];

            return array_filter([
                'vendor' => $row['vendor'] ?? '',
                'name' => $row['name'] ?? $vendor['name'] ?? '',
                'category' => $row['category'] ?? $vendor['category'] ?? '',
                'url' => $row['url'] ?? $vendor['url'] ?? '',
            ]);
        }, $rows);
    }

    /** @return array<string, string> */
    private static function row(mixed $row, string $path): array
    {
        if (!is_array($row) || array_diff(array_keys($row), self::KEYS) !== []) {
            throw new \InvalidArgumentException(
                $path.' must be a mapping with only '.implode(', ', self::KEYS).'.',
            );
        }
        $clean = [];
        $known = false;
        if (isset($row['vendor'])) {
            $vendor = $row['vendor'];
            if (!is_string($vendor) || preg_match('/^[a-z0-9][a-z0-9-]{0,63}$/D', $vendor) !== 1) {
                throw new \InvalidArgumentException(
                    $path.'.vendor must be a vendor ID such as google-analytics.',
                );
            }
            $clean['vendor'] = $vendor;
            $known = isset(ConsentTrackerVendors::VENDORS[$vendor]);
        }
        if (!$known && (!isset($row['name']) || !isset($row['category']))) {
            throw new \InvalidArgumentException(
                $path.' needs a name and a category, or the ID of a built-in vendor: '
                .implode(', ', array_keys(ConsentTrackerVendors::VENDORS)).'.',
            );
        }
        if (isset($row['name'])) {
            $clean['name'] = ConsentText::wording($row['name'], 120, $path.'.name');
        }
        if (isset($row['category'])) {
            $clean['category'] = self::category($row['category'], $path.'.category');
        }
        if (isset($row['url'])) {
            $clean['url'] = ConsentText::privacyPolicyUrl($row['url'], $path.'.url');
        }

        return $clean;
    }

    /** necessary, or a category the banner then asks about. */
    public static function category(mixed $value, string $path): string
    {
        return ConsentCategories::categoryList([$value], $path)[0];
    }
}
