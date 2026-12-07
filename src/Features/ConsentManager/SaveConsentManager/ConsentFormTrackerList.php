<?php

declare(strict_types=1);

namespace App\Features\ConsentManager\SaveConsentManager;

/**
 * The page's preview of the tracker list view: the saved trackers grouped as
 * the banner groups them. First the group that needs no consent choice
 * (category ''), then each category the banner asks about, in its order. The
 * banner adds its own measurement to the first group and enhanced analytics to
 * analytics; public/consent.js builds the same groups for visitors.
 */
final class ConsentFormTrackerList
{
    /**
     * @param array<string, mixed>                        $consent        Validated settings
     * @param list<string>                                $categories     Asked about, in order
     * @param list<array{name: string, category: string}> $tagManagerTags Served tags
     * @return list<array{category: string, tags: list<string>}>
     */
    public static function groups(array $consent, array $categories, array $tagManagerTags): array
    {
        $tags = [...$tagManagerTags, ...($consent['external_tags'] ?? [])];
        $groups = [];
        foreach (['', ...$categories] as $category) {
            $names = [];
            foreach ($tags as $tag) {
                $tagCategory = $tag['category'] === 'none' ? '' : $tag['category'];
                if ($tagCategory === $category && !in_array($tag['name'], $names, true)) {
                    $names[] = $tag['name'];
                }
            }
            $groups[] = ['category' => $category, 'tags' => $names];
        }

        return $groups;
    }
}
