<?php

declare(strict_types=1);

namespace App\Integrations\WebsiteScope;

use App\Entities\WebsiteScope\CollectionValues;
use App\Entities\WebsiteScope\ScopeId;
use App\Entities\WebsiteScope\ScopeSettingKeys;
use App\Entities\WebsiteScope\ScopeTree;
use App\Service\AggregateConfigLoader;
use App\Service\WebsiteScopeEditor;

/**
 * Collection controls' values for All websites, a group or a website, read
 * through the same layers and checks as the Collection controls page.
 */
final class CollectionScopeValues implements CollectionValues
{
    public function __construct(
        private readonly AggregateConfigLoader $deployment,
        private readonly WebsiteScopeEditor $editor,
        private readonly ScopeTree $tree,
    ) {
    }

    public function effective(?ScopeId $scope): array
    {
        $config = $this->config($scope);
        $shown = CollectionFormValues::read($config);
        try {
            // As the page would post them unchanged, so an untouched field
            // compares equal to what the page sends back.
            $values = $this->fromForm($this->toForm($shown));
        } catch (\InvalidArgumentException) {
            $values = $shown;
        }
        foreach (CollectionFormValues::invalid($config) as $key) {
            $values[$key] = null;
        }

        return $values;
    }

    public function inherited(ScopeId $scope): array
    {
        return $this->effective($this->tree->parentOf($scope));
    }

    public function fromForm(array $fields): array
    {
        return CollectionFormValues::fromForm($fields, $this->deployment);
    }

    public function toForm(array $values): array
    {
        return CollectionFormValues::toForm($values);
    }

    public function locked(): array
    {
        return array_values(array_filter(
            ScopeSettingKeys::collection(),
            fn (string $key): bool => $this->deployment->hasEnvironmentOverride($key),
        ));
    }

    /** The page shows All websites' values for a scope whose own file it cannot read. */
    private function config(?ScopeId $scope): AggregateConfigLoader
    {
        if ($scope === null) {
            return $this->deployment;
        }
        $config = $this->editor->configFor([
            'kind' => $scope->isGroup() ? 'group' : 'website',
            'id' => $scope->id(),
            'value' => $scope->value(),
        ]);

        return $config->isScopeInvalid() ? $this->deployment : $config;
    }
}
