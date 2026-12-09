<?php

declare(strict_types=1);

namespace App\Features\WebsiteScope\SaveScopeModel;

use App\Entities\WebsiteScope\ModelComparison;
use App\Entities\WebsiteScope\ModelValues;
use App\Entities\WebsiteScope\ScopeId;
use App\Entities\WebsiteScope\ScopeOverrides;
use App\Entities\WebsiteScope\ScopeSettingKeys;
use App\Entities\WebsiteScope\ScopeTree;

/**
 * Saves the data model settings someone changed for a website or group, and
 * only those, as SaveScopeSettings does for Collection controls. The model is
 * checked as a whole with the settings the scope keeps following, since a
 * query mapping must name a property in the list in effect.
 */
final class SaveScopeModel
{
    /** The model the page showed, which it posts back as JSON. */
    public const SHOWN = 'scope_shown';

    /** Older forms leave these out; they keep the value the page showed. */
    private const KEPT_WHEN_MISSING = ['page_sequence_method', 'query_parameter_persistence'];

    public function __construct(
        private readonly ScopeOverrides $overrides,
        private readonly ModelValues $model,
        private readonly ScopeTree $tree,
    ) {
    }

    /**
     * The Data model page's form.
     *
     * @param array<string, mixed> $submitted the model the form describes
     * @param string $shown the model the page showed, as it posts it back
     *
     * @return string what was saved, for the page to show
     */
    public function form(ScopeId $scope, array $submitted, string $shown): string
    {
        $shown = json_decode($shown, true);
        if (!is_array($shown)) {
            throw new \InvalidArgumentException(
                'Reload the page and try again. Nothing was saved.',
            );
        }
        $kept = array_intersect_key($shown, array_flip(self::KEPT_WHEN_MISSING));
        $submitted = $this->model->check([...$kept, ...$submitted]);
        $locked = $this->model->locked();
        $changed = array_filter(
            $submitted,
            static fn (mixed $value, string $key): bool => !in_array($key, $locked, true)
                && !ModelComparison::same($value, $shown[$key] ?? null),
            \ARRAY_FILTER_USE_BOTH,
        );
        $saved = $this->save($scope, $changed);
        $name = $this->tree->name($scope);

        return $saved === []
            ? 'Nothing changed, so nothing was saved for '.$name.'.'
            : 'Saved for '.$name.': '.ScopeSettingKeys::labels($saved).'.';
    }

    /**
     * From the command line: every setting named is saved for the scope, even
     * one equal to the broader value.
     *
     * @param array<string, mixed> $changes by setting key
     * @param bool $check only check the model, and save nothing
     *
     * @return list<string> the settings saved, or that would be
     */
    public function model(ScopeId $scope, array $changes, bool $check = false): array
    {
        $changes = array_intersect_key($changes, array_flip(ScopeSettingKeys::MODEL));

        return $this->save($scope, $changes, $check);
    }

    /**
     * @param array<string, mixed> $changes
     *
     * @return list<string>
     */
    private function save(ScopeId $scope, array $changes, bool $check = false): array
    {
        $current = $this->model->effective($scope);
        if ($current === null) {
            throw new \InvalidArgumentException(
                'The data model for '.$this->tree->name($scope).' cannot be read. '
                .'Correct its YAML first. Nothing was saved.',
            );
        }
        $merged = $this->model->check([...$current, ...$changes]);
        $set = array_intersect_key($merged, $changes);
        if ($set !== [] && !$check) {
            $this->overrides->change($scope, $set, []);
        }

        return array_keys($set);
    }
}
