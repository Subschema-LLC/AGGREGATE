<?php

declare(strict_types=1);

namespace App\Features\ConsentManager\SaveConsentManager;

use App\Entities\ConsentManager\ConsentCookieDeclaration;
use App\Entities\ConsentManager\ConsentTrackerCheck;

/**
 * The page's lists of trackers and cookies and its tracker check: form text to
 * settings and back. A tracker line is name | category | policy link | vendor
 * ID, or a vendor ID alone. The entities check the values on save.
 */
final class ConsentFormListings
{
    public const KEYS = ['trackers', 'declaration', 'tracker_check'];
    private const TRACKER_COLUMNS = ['name', 'category', 'url', 'vendor'];

    /**
     * @param array<string, mixed> $form
     * @return array<string, mixed> null for a setting that becomes empty
     */
    public static function changes(array $form): array
    {
        $changes = [];
        if (array_key_exists('trackers', $form)) {
            $changes['trackers'] = array_map(
                static fn (array $row): array => array_keys($row) === ['name']
                    ? ['vendor' => $row['name']]
                    : $row,
                ConsentFormRows::parse($form['trackers'], self::TRACKER_COLUMNS, 'tracker list'),
            ) ?: null;
        }
        if (array_key_exists('declaration', $form)) {
            $changes['declaration'] = ConsentFormRows::parse(
                $form['declaration'],
                ConsentCookieDeclaration::KEYS,
                'cookie list',
            ) ?: null;
        }
        if (array_key_exists('tracker_check', $form)) {
            $changes['tracker_check'] = self::trackerCheck($form['tracker_check']) ?: null;
        }

        return $changes;
    }

    /**
     * @param array<string, mixed> $consent
     * @return array<string, mixed>
     */
    public static function values(array $consent): array
    {
        $check = $consent['tracker_check'] ?? [];

        return [
            'trackers' => implode("\n", array_map(
                static fn (array $row): string => array_keys($row) === ['vendor']
                    ? $row['vendor']
                    : ConsentFormRows::format([$row], self::TRACKER_COLUMNS),
                $consent['trackers'] ?? [],
            )),
            'declaration' => ConsentFormRows::format(
                $consent['declaration'] ?? [],
                ConsentCookieDeclaration::KEYS,
            ),
            'tracker_check' => [
                'value' => $check['value'] ?? '',
                'site_hosts' => implode("\n", $check['site_hosts'] ?? []),
                'expected' => implode("\n", $check['expected'] ?? []),
                'match' => ConsentFormRows::format(array_map(static fn (array $row): array => [
                    'tracker' => $row['tracker'],
                    'hosts' => implode(', ', $row['hosts'] ?? []),
                    'cookies' => implode(', ', $row['cookies'] ?? []),
                ], $check['match'] ?? []), ConsentTrackerCheck::MATCH_KEYS),
            ],
        ];
    }

    /**
     * A rejected submission's entries, shown again over the saved values.
     *
     * @param array<string, mixed> $submitted
     * @param array<string, mixed> $form
     * @return array<string, mixed>
     */
    public static function fromSubmission(array $submitted, array $form): array
    {
        foreach (['trackers', 'declaration'] as $key) {
            if (is_string($submitted[$key] ?? null)) {
                $form[$key] = $submitted[$key];
            }
        }
        foreach (array_keys($form['tracker_check']) as $key) {
            if (is_string($submitted['tracker_check'][$key] ?? null)) {
                $form['tracker_check'][$key] = $submitted['tracker_check'][$key];
            }
        }

        return $form;
    }

    /** @return array<string, mixed> */
    private static function trackerCheck(mixed $form): array
    {
        if (!is_array($form) || array_diff(array_keys($form), ConsentTrackerCheck::KEYS) !== []
            || !is_string($form['value'] ?? '')
        ) {
            throw new \InvalidArgumentException(
                'The tracker check settings were malformed. Nothing was saved.',
            );
        }
        $match = [];
        $rows = ConsentFormRows::parse(
            $form['match'] ?? '',
            ConsentTrackerCheck::MATCH_KEYS,
            'tracker addresses',
        );
        foreach ($rows as $row) {
            $match[] = array_filter([
                'tracker' => $row['tracker'] ?? '',
                'hosts' => ConsentFormRows::entries('/[\s,]+/', $row['hosts'] ?? ''),
                'cookies' => ConsentFormRows::entries('/,/', $row['cookies'] ?? ''),
            ]);
        }

        return array_filter([
            'value' => trim($form['value'] ?? ''),
            'site_hosts' => ConsentFormRows::lines($form['site_hosts'] ?? '', 'site addresses'),
            'expected' => ConsentFormRows::lines($form['expected'] ?? '', 'expected addresses'),
            'match' => $match,
        ]);
    }
}
