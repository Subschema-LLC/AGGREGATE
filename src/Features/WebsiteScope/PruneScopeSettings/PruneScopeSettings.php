<?php

declare(strict_types=1);

namespace App\Features\WebsiteScope\PruneScopeSettings;

use App\Entities\WebsiteScope\CollectionValues;
use App\Entities\WebsiteScope\ModelComparison;
use App\Entities\WebsiteScope\ModelValues;
use App\Entities\WebsiteScope\ScopeId;
use App\Entities\WebsiteScope\ScopeOverrides;
use App\Entities\WebsiteScope\ScopeSettingKeys;
use App\Entities\WebsiteScope\ScopeTree;

/**
 * Finds the settings a website or group sets to the same value as the
 * broader setting, which the page labels "same as …", and can remove them.
 *
 * Such a setting stays the scope's own: it no longer follows a later change
 * to its group or All websites. Older saves kept a whole section or model,
 * so many of these are leftovers rather than choices. Removing one changes
 * nothing today; from then on the scope follows the broader value.
 */
final class PruneScopeSettings
{
    public function __construct(
        private readonly ScopeOverrides $overrides,
        private readonly ScopeTree $tree,
        private readonly CollectionValues $collection,
        private readonly ModelValues $model,
    ) {
    }

    /**
     * @param bool $check only list them, and remove nothing
     *
     * @return list<array{scope: string, name: string, keys: list<string>}>
     *   each website or group with such settings, by setting key
     */
    public function prune(bool $check = true): array
    {
        $found = [];
        foreach ($this->tree->withSettings() as $scope) {
            $keys = $this->sameAsBroader($scope);
            if ($keys === []) {
                continue;
            }
            if (!$check) {
                $this->overrides->change($scope, [], $keys);
            }
            $found[] = [
                'scope' => $scope->value(),
                'name' => $this->tree->name($scope),
                'keys' => $keys,
            ];
        }

        return $found;
    }

    /**
     * @return list<string>
     */
    private function sameAsBroader(ScopeId $scope): array
    {
        $own = array_keys($this->overrides->own($scope));
        if ($own === []) {
            return [];
        }
        $locked = [...$this->collection->locked(), ...$this->model->locked()];
        $values = [
            ...$this->collection->effective($scope),
            ...($this->model->effective($scope) ?? []),
        ];
        $inherited = [
            ...$this->collection->inherited($scope),
            ...($this->model->inherited($scope) ?? []),
        ];
        $same = [];
        foreach ($own as $key) {
            if (in_array($key, $locked, true) || !ScopeSettingKeys::isScopeSetting($key)
                || !array_key_exists($key, $values) || !array_key_exists($key, $inherited)) {
                continue;
            }
            if (ModelComparison::same($values[$key], $inherited[$key])) {
                $same[] = $key;
            }
        }

        return $same;
    }
}
