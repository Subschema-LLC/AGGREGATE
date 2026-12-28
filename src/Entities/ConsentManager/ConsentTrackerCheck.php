<?php

declare(strict_types=1);

namespace App\Entities\ConsentManager;

/**
 * The built-in banner's optional tracker check (consent_manager.tracker_check).
 *
 * A tester who opens the website with ?check_trackers=<value> gets a report in
 * the browser console of what the page requested and stored that these settings
 * do not list. It is the check CHECK by Subschema has: both banners load
 * micro-consent-dropins/js/tracker-check.js. Off without a value; while off,
 * the browser gets nothing about it. The value is a switch and not a secret,
 * since anyone can read it in the banner script. The check sees one page in one
 * browser: it is not a scan of the website.
 */
final class ConsentTrackerCheck
{
    public const KEYS = ['value', 'site_hosts', 'expected', 'match'];
    public const MATCH_KEYS = ['tracker', 'hosts', 'cookies'];
    public const MAX_ENTRIES = 100;
    public const MAX_MATCH_ENTRIES = 20;
    public const VALUE_PATTERN = '/^(?!off$)[A-Za-z0-9_-]{1,64}$/D';
    /** A host, which covers its subdomains, an optional path start and one parameter start. */
    private const ADDRESS = '~^(?:https?://)?[a-z0-9-]+(?:\.[a-z0-9-]+)+(?:/[^\s?#]*)?'
        .'(?:\?[^=&#\s]+=[^&#\s]*)?$~Di';

    /** @return array<string, mixed> */
    public static function validate(mixed $settings, string $path): array
    {
        if (!is_array($settings) || ($settings !== [] && array_is_list($settings))
            || array_diff(array_keys($settings), self::KEYS) !== []
        ) {
            throw new \InvalidArgumentException(
                $path.' supports only '.implode(', ', self::KEYS).'.',
            );
        }
        $result = [];
        $value = $settings['value'] ?? '';
        if (!is_string($value)
            || ($value !== '' && preg_match(self::VALUE_PATTERN, $value) !== 1)
        ) {
            throw new \InvalidArgumentException(
                $path.'.value must be 1–64 letters, digits, - or _, and not off. '
                .'Quote it in YAML; leave it out to turn the check off.',
            );
        }
        if ($value !== '') {
            $result['value'] = $value;
        }
        foreach (['site_hosts', 'expected'] as $key) {
            $hosts = self::addresses($settings[$key] ?? [], $path.'.'.$key, self::MAX_ENTRIES);
            if ($hosts !== []) {
                $result[$key] = $hosts;
            }
        }
        $match = self::matchRows($settings['match'] ?? [], $path.'.match');

        return $match === [] ? $result : $result + ['match' => $match];
    }

    /**
     * What the check compares with, beyond the banner's own settings: each
     * served tag manager tag with its script address. Null while it is off.
     *
     * @param array<string, mixed>                                      $validated
     * @param list<array{name: string, category: string, src?: string}> $tagManagerTags
     * @return array<string, mixed>|null
     */
    public static function toBrowserConfig(array $validated, array $tagManagerTags): ?array
    {
        if (!isset($validated['value'])) {
            return null;
        }

        return array_filter([
            'value' => $validated['value'],
            'siteHosts' => $validated['site_hosts'] ?? [],
            'expected' => $validated['expected'] ?? [],
            'match' => $validated['match'] ?? [],
            'tags' => $tagManagerTags,
        ], static fn (mixed $entry): bool => $entry !== []);
    }

    /**
     * Adds where the check's own file is, absolute so that a copy of the banner
     * hosted elsewhere finds it too. Without a valid address the banner looks
     * beside its own script.
     *
     * @param array<string, mixed> $browser The whole browser configuration
     * @param \Closure(): string   $bannerAddress
     * @return array<string, mixed>
     */
    public static function withAddress(array $browser, \Closure $bannerAddress): array
    {
        if (isset($browser['trackerCheck'])) {
            try {
                $browser['trackerCheck']['file'] = $bannerAddress().'?tracker_check=1&min=1';
            } catch (\RuntimeException) {
                return $browser;
            }
        }

        return $browser;
    }

    /** @return list<array{tracker: string, hosts?: list<string>, cookies?: list<string>}> */
    private static function matchRows(mixed $rows, string $path): array
    {
        if (!is_array($rows) || !array_is_list($rows) || count($rows) > self::MAX_ENTRIES) {
            throw new \InvalidArgumentException(
                $path.' must be a list of at most '.self::MAX_ENTRIES.' rows.',
            );
        }
        $result = [];
        foreach ($rows as $index => $row) {
            $at = $path.'['.$index.']';
            if (!is_array($row) || array_diff(array_keys($row), self::MATCH_KEYS) !== []) {
                throw new \InvalidArgumentException(
                    $at.' must be a mapping with only '.implode(', ', self::MATCH_KEYS).'.',
                );
            }
            $clean = array_filter([
                'hosts' => self::addresses(
                    $row['hosts'] ?? [],
                    $at.'.hosts',
                    self::MAX_MATCH_ENTRIES,
                ),
                'cookies' => self::cookieNames($row['cookies'] ?? [], $at.'.cookies'),
            ]);
            if ($clean === []) {
                throw new \InvalidArgumentException($at.' needs hosts, cookies or both.');
            }
            $result[] = [
                'tracker' => ConsentText::wording($row['tracker'] ?? null, 120, $at.'.tracker'),
            ] + $clean;
        }

        return $result;
    }

    /** @return list<string> */
    private static function addresses(mixed $value, string $path, int $limit): array
    {
        foreach (self::entries($value, $path, $limit) as $address) {
            if (strlen($address) > 512 || preg_match(self::ADDRESS, $address) !== 1) {
                throw new \InvalidArgumentException(
                    $path.' entries must each be a host such as cdn.example.com, '
                    .'with an optional path start.',
                );
            }
        }

        return array_values(array_unique($value));
    }

    /** @return list<string> */
    private static function cookieNames(mixed $value, string $path): array
    {
        foreach (self::entries($value, $path, self::MAX_MATCH_ENTRIES) as $name) {
            $fixed = str_replace('*', '', $name);
            if (strlen($name) > 256 || preg_match('/^[^\p{Cc},;]+$/Du', $name) !== 1
                || strlen($fixed) < (str_contains($name, '*') ? 3 : 1)
            ) {
                throw new \InvalidArgumentException(
                    $path.' entries must each be one cookie or storage name; * stands for '
                    .'a part that changes, beside at least three fixed characters.',
                );
            }
        }

        return array_values(array_unique($value));
    }

    /** @return list<string> */
    private static function entries(mixed $value, string $path, int $limit): array
    {
        if (!is_array($value) || !array_is_list($value) || count($value) > $limit
            || array_filter($value, 'is_string') !== $value
        ) {
            throw new \InvalidArgumentException(
                $path.' must be a list of at most '.$limit.' text entries.',
            );
        }

        return $value;
    }
}
