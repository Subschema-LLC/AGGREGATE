<?php

declare(strict_types=1);

namespace App\Integrations\WebsiteScope;

use App\Entities\WebsiteScope\ModelValues;
use App\Entities\WebsiteScope\ScopeId;
use App\Entities\WebsiteScope\ScopeSettingKeys;
use App\Entities\WebsiteScope\ScopeTree;
use App\Service\AggregateConfigLoader;
use App\Service\CustomDataSettings;
use App\Service\WebsiteScopeEditor;

/**
 * The data model through CustomDataSettings, over the YAML layers the
 * resolver merges for a website or group.
 */
final class ModelScopeValues implements ModelValues
{
    public function __construct(
        private readonly AggregateConfigLoader $deployment,
        private readonly WebsiteScopeEditor $editor,
        private readonly ScopeTree $tree,
    ) {
    }

    public function effective(?ScopeId $scope): ?array
    {
        $config = $scope === null ? $this->deployment : $this->editor->configFor([
            'kind' => $scope->isGroup() ? 'group' : 'website',
            'id' => $scope->id(),
            'value' => $scope->value(),
        ]);
        try {
            return (new CustomDataSettings($config))->toArray();
        } catch (\Throwable) {
            return null;
        }
    }

    public function inherited(ScopeId $scope): ?array
    {
        return $this->effective($this->tree->parentOf($scope));
    }

    public function check(array $model): array
    {
        return (new CustomDataSettings($this->deployment))->validate($model);
    }

    public function locked(): array
    {
        return array_values(array_filter(
            ScopeSettingKeys::MODEL,
            fn (string $key): bool => $this->deployment->hasEnvironmentOverride($key),
        ));
    }
}
