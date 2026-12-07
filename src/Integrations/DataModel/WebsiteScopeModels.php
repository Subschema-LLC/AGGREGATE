<?php

declare(strict_types=1);

namespace App\Integrations\DataModel;

use App\Entities\DataModel\ScopeModels;
use App\Service\CustomDataSettings;
use App\Service\WebsiteConfigManager;
use App\Service\WebsiteScopeCatalog;

/**
 * Reads the deployment model from CustomDataSettings and the website and group
 * models from the website scope files, naming each scope as the dashboard does.
 */
final class WebsiteScopeModels implements ScopeModels
{
    public function __construct(
        private readonly CustomDataSettings $settings,
        private readonly WebsiteScopeCatalog $catalog,
        private readonly WebsiteConfigManager $websites,
    ) {
    }

    public function deploymentProperties(): array
    {
        return $this->settings->properties();
    }

    public function scopeProperties(): array
    {
        if ($this->catalog->hasLoadError()) {
            return [];
        }
        $scopes = [];
        foreach ($this->catalog->overlayDocuments() as $document) {
            $properties = $document['values'][CustomDataSettings::PROPERTIES_KEY] ?? null;
            if (!$document['ok'] || !is_array($properties)) {
                continue;
            }
            $scopes[] = [
                'label' => $this->label($document),
                'properties' => array_filter(
                    $properties,
                    static fn (mixed $definition, mixed $key): bool => is_string($key)
                        && is_array($definition),
                    ARRAY_FILTER_USE_BOTH,
                ),
            ];
        }

        return $scopes;
    }

    /**
     * @param array{kind: string, id: string, label: string} $document
     */
    private function label(array $document): string
    {
        if ($document['kind'] === 'website') {
            $name = $this->websites->findOneById($document['id'])['name'] ?? null;

            return is_string($name) && $name !== '' ? $name : $document['id'];
        }

        return $document['label'];
    }
}
