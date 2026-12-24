<?php

declare(strict_types=1);

namespace App\Entities\ConsentManager;

/**
 * What a website says it uses, and the check that compares a page with it:
 * consent_manager's trackers, declaration and tracker_check. Each is optional
 * and reaches the browser only when set.
 */
final class ConsentListings
{
    public const KEYS = ['trackers', 'declaration', 'tracker_check'];

    /**
     * @param array<string, mixed> $settings
     * @return array<string, mixed>
     */
    public static function validate(array $settings, string $path): array
    {
        $result = [];
        if (array_key_exists('trackers', $settings)) {
            $result['trackers'] = ConsentTrackers::validate(
                $settings['trackers'],
                $path.'.trackers',
            );
        }
        if (array_key_exists('declaration', $settings)) {
            $result['declaration'] = ConsentCookieDeclaration::validate(
                $settings['declaration'],
                $path.'.declaration',
            );
        }
        if (array_key_exists('tracker_check', $settings)) {
            $result['tracker_check'] = ConsentTrackerCheck::validate(
                $settings['tracker_check'],
                $path.'.tracker_check',
            );
        }

        return array_filter($result);
    }

    /**
     * The categories the rows name, which the banner then asks about.
     *
     * @param array<string, mixed> $validated
     * @return list<string>
     */
    public static function categories(array $validated): array
    {
        return array_values(array_diff(array_unique([
            ...array_column(ConsentTrackers::resolved($validated['trackers'] ?? []), 'category'),
            ...array_column($validated['declaration'] ?? [], 'category'),
        ]), [ConsentTrackers::NECESSARY]));
    }

    /**
     * @param array<string, mixed>                                      $validated
     * @param list<array{name: string, category: string, src?: string}> $tagManagerTags
     * @return array<string, mixed>
     */
    public static function toBrowserConfig(array $validated, array $tagManagerTags): array
    {
        return array_filter([
            'trackers' => ConsentTrackers::resolved($validated['trackers'] ?? []),
            'declaration' => $validated['declaration'] ?? [],
            'trackerCheck' => ConsentTrackerCheck::toBrowserConfig(
                $validated['tracker_check'] ?? [],
                $tagManagerTags,
            ),
        ]);
    }
}
