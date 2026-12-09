<?php

declare(strict_types=1);

namespace App\Features\WebsiteScope\SaveScopeSettings;

use App\Entities\WebsiteScope\CollectionValues;
use App\Entities\WebsiteScope\ScopeId;
use App\Entities\WebsiteScope\ScopeOverrides;
use App\Entities\WebsiteScope\ScopeSettingKeys;
use App\Entities\WebsiteScope\ScopeTree;

/**
 * Saves the settings someone changed for a website or group, and only those.
 *
 * The page posts every field, and in SHOWN the values it showed. A field whose
 * value still matches what the page showed is left alone, so an inherited
 * setting keeps following the broader one. Nothing is removed: that takes a
 * reset. Comparing with what the page showed, not with what is in effect now,
 * means a change made for All websites while the page was open cannot turn an
 * untouched field into this scope's own value.
 */
final class SaveScopeSettings
{
    public const SHOWN = 'scope_shown';

    public function __construct(
        private readonly ScopeOverrides $overrides,
        private readonly CollectionValues $collection,
        private readonly ScopeTree $tree,
    ) {
    }

    /**
     * Collection controls as the page posts them.
     *
     * @param array<string, mixed> $post
     *
     * @return string what was saved, for the page to show
     */
    public function collectionForm(ScopeId $scope, array $post): string
    {
        $shown = json_decode((string) ($post[self::SHOWN] ?? ''), true);
        if (!is_array($shown)) {
            throw new \InvalidArgumentException(
                'Reload the page and try again. Nothing was saved.',
            );
        }
        $saved = $this->write($scope, self::changed(
            $this->collection->fromForm($post),
            $shown,
            $this->collection->locked(),
        ));
        $name = $this->tree->name($scope);

        return $saved === []
            ? 'Nothing changed, so nothing was saved for '.$name.'.'
            : 'Saved for '.$name.': '.ScopeSettingKeys::labels($saved).'.';
    }

    /**
     * Collection controls from the command line: every setting named is saved
     * for the scope, even one equal to the broader value, with the page's checks.
     *
     * @param array<string, mixed> $changes by setting key
     * @param bool $check only check the values, and save nothing
     *
     * @return list<string> the settings saved, or that would be
     */
    public function collection(ScopeId $scope, array $changes, bool $check = false): array
    {
        $current = $this->collection->effective($scope);
        $values = $this->collection->fromForm(
            $this->collection->toForm([...$current, ...$changes]),
        );
        $set = array_intersect_key($values, $changes);

        return $check ? array_keys($set) : $this->write($scope, $set);
    }

    /**
     * The settings to save: those whose value differs from what was shown.
     *
     * @param array<string, mixed> $submitted
     * @param array<string, mixed> $shown
     * @param list<string> $locked settings an environment variable sets
     *
     * @return array<string, mixed>
     */
    public static function changed(array $submitted, array $shown, array $locked): array
    {
        return array_filter(
            $submitted,
            static fn (mixed $value, string $key): bool => !in_array($key, $locked, true)
                && (!array_key_exists($key, $shown) || $shown[$key] !== $value),
            \ARRAY_FILTER_USE_BOTH,
        );
    }

    /**
     * @param array<string, mixed> $set
     *
     * @return list<string>
     */
    private function write(ScopeId $scope, array $set): array
    {
        $set = array_filter(
            $set,
            static fn (string $key): bool => ScopeSettingKeys::isScopeSetting($key),
            \ARRAY_FILTER_USE_KEY,
        );
        if ($set !== []) {
            $this->overrides->change($scope, $set, []);
        }

        return array_keys($set);
    }
}
