<?php

declare(strict_types=1);

namespace App\Features\WebsiteScope\ResetScopeSettings;

use App\Entities\WebsiteScope\ScopeId;
use App\Entities\WebsiteScope\ScopeOverrides;
use App\Entities\WebsiteScope\ScopeSettingKeys;
use App\Entities\WebsiteScope\ScopeTree;

/**
 * "Reset to inherited": removes a website's or group's own value for each
 * setting named, so it follows its group or All websites again.
 */
final class ResetScopeSettings
{
    /** The page's "Reset all" button posts this in place of a setting. */
    public const ALL = 'all';

    public function __construct(
        private readonly ScopeOverrides $overrides,
        private readonly ScopeTree $tree,
    ) {
    }

    /**
     * One Collection controls setting, or ALL of them, from the page.
     *
     * @return string what was reset, for the page to show
     */
    public function collectionForm(ScopeId $scope, string $key): string
    {
        $keys = $key === self::ALL ? ScopeSettingKeys::collection() : [$key];
        if (array_diff($keys, ScopeSettingKeys::collection()) !== []) {
            throw new \InvalidArgumentException('That setting cannot vary by website.');
        }
        $removed = $this->reset($scope, $keys);
        $name = $this->tree->name($scope);
        if ($removed === []) {
            return 'Nothing to reset: '.$name.' already follows the broader setting.';
        }
        $parent = $this->tree->parentOf($scope);
        $from = $parent === null ? 'All websites' : $this->tree->name($parent);
        $follow = count($removed) === 1 ? 'It now follows ' : 'They now follow ';

        return 'Reset for '.$name.': '.ScopeSettingKeys::labels($removed).'. '.$follow.$from.'.';
    }

    /**
     * @param list<string> $keys the settings to reset; one the scope does not
     *                           set itself already follows and is skipped
     * @param bool $check only say what would be reset
     *
     * @return list<string> the settings that were reset, or would be
     */
    public function reset(ScopeId $scope, array $keys, bool $check = false): array
    {
        $own = array_keys($this->overrides->own($scope));
        $removed = array_values(array_intersect($keys, $own));
        if ($removed !== [] && !$check) {
            $this->overrides->change($scope, [], $removed);
        }

        return $removed;
    }
}
