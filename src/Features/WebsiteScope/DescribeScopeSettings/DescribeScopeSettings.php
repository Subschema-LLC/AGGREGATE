<?php

declare(strict_types=1);

namespace App\Features\WebsiteScope\DescribeScopeSettings;

use App\Entities\WebsiteScope\CollectionValues;
use App\Entities\WebsiteScope\ModelComparison;
use App\Entities\WebsiteScope\ModelValues;
use App\Entities\WebsiteScope\ScopeId;
use App\Entities\WebsiteScope\ScopeOverrides;
use App\Entities\WebsiteScope\ScopeSettingKeys;
use App\Entities\WebsiteScope\ScopeTree;
use App\Entities\WebsiteScope\SettingSource;

/**
 * Says, for each setting of a website or group, where its value comes from,
 * as the page's label beside the field and app:config get show it.
 */
final class DescribeScopeSettings
{
    public function __construct(
        private readonly ScopeOverrides $overrides,
        private readonly ScopeTree $tree,
        private readonly CollectionValues $collection,
        private readonly ModelValues $model,
    ) {
    }

    /**
     * Collection controls for a website or group, as its page shows them.
     *
     * @return array{sources: array<string, SettingSource>, shown: string, own: list<string>}
     *   each setting's source, the values for the page to post back, and the
     *   names of the settings the scope sets itself, for "Reset all"
     */
    public function collection(ScopeId $scope): array
    {
        return $this->page(
            $scope,
            $this->collection->effective($scope),
            $this->collection->inherited($scope),
            $this->collection->locked(),
        );
    }

    /**
     * The data model for a website or group, as its page shows it; null when
     * its YAML cannot be read as a valid model.
     *
     * @return array{sources: array<string, SettingSource>, shown: string, own: list<string>}|null
     */
    public function model(ScopeId $scope): ?array
    {
        $values = $this->model->effective($scope);

        return $values === null ? null : $this->page(
            $scope,
            $values,
            $this->model->inherited($scope) ?? [],
            $this->model->locked(),
        );
    }

    /**
     * @param array<string, mixed> $values
     * @param array<string, mixed> $inherited
     * @param list<string> $locked
     *
     * @return array{sources: array<string, SettingSource>, shown: string, own: list<string>}
     */
    private function page(ScopeId $scope, array $values, array $inherited, array $locked): array
    {
        $sources = $this->describe($scope, $values, $inherited, $locked);
        $own = array_keys(array_filter(
            $sources,
            static fn (SettingSource $source): bool => $source->canReset(),
        ));

        return [
            'sources' => $sources,
            'shown' => json_encode($values, \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_SLASHES),
            'own' => array_map(ScopeSettingKeys::label(...), $own),
        ];
    }

    /**
     * @param array<string, mixed> $values the values in effect, by setting key
     * @param array<string, mixed> $inherited the values without the scope's own
     * @param list<string> $locked settings an environment variable sets
     *
     * @return array<string, SettingSource> by setting key, for each key in $values
     */
    public function describe(ScopeId $scope, array $values, array $inherited, array $locked): array
    {
        $layers = new ScopeLayers(
            $this->overrides->own($scope),
            $this->parentLayer($scope),
            $scope->isGroup() ? $this->tree->groupWord() : 'website',
            $scope->isGroup() ? $this->websiteOverrides($scope) : [],
        );
        $sources = [];
        foreach (array_keys($values) as $key) {
            $same = ModelComparison::same($values[$key] ?? null, $inherited[$key] ?? null);
            $sources[$key] = $layers->source($key, $same, in_array($key, $locked, true));
        }

        return $sources;
    }

    /**
     * @return array{name: string, own: array<string, mixed>}
     */
    private function parentLayer(ScopeId $scope): array
    {
        $parent = $this->tree->parentOf($scope);
        if ($parent === null) {
            return ['name' => 'All websites', 'own' => []];
        }

        return [
            'name' => $this->tree->name($parent).' ('.$this->tree->groupWord().')',
            'own' => $this->overrides->own($parent),
        ];
    }

    /**
     * @return list<array<string, mixed>> the own settings of each website in the group
     */
    private function websiteOverrides(ScopeId $group): array
    {
        return array_map(
            fn (ScopeId $website): array => $this->overrides->own($website),
            $this->tree->websitesIn($group),
        );
    }
}
