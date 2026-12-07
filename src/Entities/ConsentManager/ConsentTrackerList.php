<?php

declare(strict_types=1);

namespace App\Entities\ConsentManager;

/**
 * The built-in banner's optional tracker list view (consent_manager.tracker_list).
 *
 * The view lists the trackers the website accounts for in its own settings,
 * grouped by consent category: Aggregate's own measurement, the enabled tag
 * manager tags and external_tags. It reads configuration only; nothing scans
 * or crawls the website, so the list is only as complete as that configuration.
 * Off by default; while off, the browser gets nothing about it.
 */
final class ConsentTrackerList
{
    public const KEYS = ['enabled'];

    /** @return array{enabled: bool} */
    public static function validate(mixed $settings, string $path): array
    {
        if (!is_array($settings) || ($settings !== [] && array_is_list($settings))
            || array_diff(array_keys($settings), self::KEYS) !== []
        ) {
            throw new \InvalidArgumentException(
                $path.' supports only '.implode(', ', self::KEYS).'.',
            );
        }
        $enabled = $settings['enabled'] ?? false;
        if (!is_bool($enabled)) {
            throw new \InvalidArgumentException($path.'.enabled must be a YAML boolean.');
        }

        return ['enabled' => $enabled];
    }

    /**
     * What the view needs beyond the banner's other settings: the name and
     * category of each enabled tag manager tag, where category none means the
     * tag runs without a consent choice. external_tags and the category labels
     * already reach the banner. Nothing while the view is off.
     *
     * @param array<string, mixed>                        $validated
     * @param list<array{name: string, category: string}> $tagManagerTags
     * @return array{tags: list<array{name: string, category: string}>}|null
     */
    public static function toBrowserConfig(array $validated, array $tagManagerTags): ?array
    {
        if (($validated['enabled'] ?? false) !== true) {
            return null;
        }
        $tags = [];
        foreach ($tagManagerTags as $tag) {
            $name = $tag['name'] ?? null;
            $category = $tag['category'] ?? null;
            $entry = ['name' => $name, 'category' => $category];
            if (is_string($name) && preg_match('/^[A-Za-z][A-Za-z0-9_-]{0,63}$/D', $name) === 1
                && is_string($category)
                && preg_match('/^[a-z][a-z0-9_-]{0,31}$/D', $category) === 1
                && !in_array($entry, $tags, true)
            ) {
                $tags[] = $entry;
            }
        }

        return ['tags' => $tags];
    }
}
